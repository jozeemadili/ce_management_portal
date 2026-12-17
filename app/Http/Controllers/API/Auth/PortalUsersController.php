<?php

namespace App\Http\Controllers\API\Auth;


use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\InsurerIntermediary;
use App\Models\PRODUCT;
use App\Models\PRODUCTCONDITION;
use App\Models\User;
use App\Services\AccountLogin;
use App\Services\SmsService;
use App\TIRAClient\Scripts\Classes\Utils;
use App\TIRAClient\Scripts\Classes\TIRAClient;
use App\TIRAClient\Scripts\Classes\EsbClient;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB; 


class PortalUsersController extends Controller
{
    /**
     * Security & Settings > System Users: search (name, phone, email),
     * filter by role / status, reset passwords, activate / deactivate, and
     * create logins for members. Super admins see every user; anyone else
     * only users who are members of their churches (ChurchScope).
     */
    public function get(Request $request)
    {
        $q = trim((string) $request->get('q'));
        $digits = ltrim(preg_replace('/\D/', '', $q), '0');
        if (strlen($digits) > 9 && str_starts_with($digits, '255')) {
            $digits = substr($digits, 3);
        }

        $base = $this->visibleUsers();
        $users = (clone $base)
            ->with('member.church')
            ->when($q !== '', function ($query) use ($q, $digits) {
                $like = '%' . mb_strtolower($q) . '%';
                $query->where(function ($w) use ($like, $digits) {
                    $w->whereRaw('LOWER(first_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(CONCAT(first_name, ' ', COALESCE(last_name, ''))) LIKE ?", [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                    if (strlen($digits) >= 3) {
                        $w->orWhereRaw("CONCAT('', mobile) LIKE ?", ['%' . $digits . '%']);
                    }
                });
            })
            ->when($request->get('role') === 'admin', fn ($w) => $w->where('role', 'ADMIN'))
            ->when($request->get('role') === 'user', fn ($w) => $w->where('role', '!=', 'ADMIN'))
            ->when(in_array($request->get('status'), ['Active', 'Inactive'], true), fn ($w) => $w->where('status', $request->get('status')))
            ->when($request->get('status') === 'must_change', fn ($w) => $w->where('must_change_password', true))
            ->orderBy('first_name')->orderBy('last_name')
            ->paginate(20)
            ->withQueryString();

        $stats = [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('status', 'Active')->count(),
            'admins' => (clone $base)->where('role', 'ADMIN')->count(),
            'must_change' => (clone $base)->where('must_change_password', true)->count(),
        ];

        return view('admin.security.users', [
            'users' => $users,
            'stats' => $stats,
            'q' => $q,
            'iAmAdmin' => Auth::user()->role === 'ADMIN',
            'initialPassword' => AccountLogin::defaultPassword(),
        ]);
    }

    /** Old search form (POST): now just the list with ?q=. */
    public function search(Request $request)
    {
        $q = $request->input('q') ?? $request->input('cname') ?? $request->input('phone_number') ?? $request->input('id_number');

        return redirect()->route('portal-users', array_filter(['q' => $q]));
    }

    /**
     * Resets a user's password to the initial password; they must choose
     * their own at the next login. Signs them out of the mobile app.
     */
    public function resetPassword(User $user)
    {
        $this->assertCanManage($user);

        $user->password = Hash::make(AccountLogin::defaultPassword());
        $user->must_change_password = true;
        $user->save();
        DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $user->id)->delete();
        \App\Models\ProgramAuditLog::record('user.password_reset', $user, null, ['by' => Auth::id()]);

        return back()->with('success', 'Password of ' . $this->name($user) . ' reset to the initial password <b>' . e(AccountLogin::defaultPassword())
            . '</b>. They log in with ' . ($user->mobile ? '0' . $user->mobile : $user->email) . ' and must choose their own password straight away.');
    }

    public function setStatus(User $user, string $status)
    {
        abort_unless(in_array($status, ['Active', 'Inactive'], true), 404);
        $this->assertCanManage($user);

        if ($status === 'Inactive') {
            abort_if((int) $user->id === (int) Auth::id(), 422, "You can't deactivate your own account.");
            abort_if($user->role === 'ADMIN' && User::where('role', 'ADMIN')->where('status', 'Active')->count() <= 1, 422, 'This is the only active super admin.');
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $user->id)->delete();
        }
        $old = ['status' => $user->status];
        $user->update(['status' => $status]);
        \App\Models\ProgramAuditLog::record('user.status_changed', $user, $old, ['status' => $status]);

        return back()->with('success', $this->name($user) . ($status === 'Active' ? ' can log in again.' : ' is deactivated and can no longer log in.'));
    }

    /** Members of my churches who have no login yet (Select2 look-up). */
    public function memberCandidates(Request $request)
    {
        $like = '%' . mb_strtolower(trim((string) $request->q)) . '%';
        $members = \App\Models\Member::query()
            ->whereNull('user_id')
            ->where('member_type', 'member')
            ->where('is_training', false)
            ->when(Auth::user()->role !== 'ADMIN', fn ($w) => $w->whereIn('church_id', app(\App\Services\ChurchScope::class)->ids()))
            ->when(trim((string) $request->q) !== '', fn ($w) => $w->where(fn ($x) => $x->whereRaw('LOWER(first_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                ->orWhereRaw("LOWER(CONCAT(first_name, ' ', COALESCE(last_name, ''))) LIKE ?", [$like])
                ->when(preg_replace('/\D/', '', (string) $request->q) !== '', fn ($p) => $p->orWhere('phone', 'like', '%' . ltrim(preg_replace('/\D/', '', (string) $request->q), '0') . '%'))))
            ->with('church:id,name')
            ->orderBy('first_name')->limit(20)
            ->get(['id', 'first_name', 'last_name', 'phone', 'church_id']);

        return response()->json(['results' => $members->map(fn ($m) => [
            'id' => $m->id,
            'text' => trim($m->first_name . ' ' . $m->last_name) . ($m->phone ? ' (' . $m->phone . ')' : ' (no phone)') . ' - ' . optional($m->church)->name,
        ])]);
    }

    /** Creates a login for a member (initial password, change at first login). */
    public function createLogin(Request $request)
    {
        $data = $request->validate(['member_id' => 'required|integer|exists:members,id']);
        $member = \App\Models\Member::findOrFail($data['member_id']);
        if (Auth::user()->role !== 'ADMIN') {
            app(\App\Services\ChurchScope::class)->authorize((int) $member->church_id, 'This person is not in one of your churches.');
        }
        abort_if($member->user_id, 422, $this->memberName($member) . ' already has a login.');

        $mobile = AccountLogin::normaliseMobile($member->phone);
        if (!$mobile) {
            return back()->withErrors(['member_id' => $this->memberName($member) . ' has no valid phone number. Add one on the member first.']);
        }
        if (User::where('mobile', $mobile)->exists()) {
            return back()->withErrors(['member_id' => '0' . $mobile . ' is already the login of another user. If it is the same person, merge them under Duplicate Members.']);
        }
        $email = $member->email ? mb_strtolower($member->email) : null;
        if ($email && User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $email = null;
        }

        $user = AccountLogin::createMemberUser($member->first_name, $member->last_name ?: '-', $mobile, $email, Auth::id());
        $member->update(['user_id' => $user->id]);
        \App\Models\ProgramAuditLog::record('user.login_created', $user, null, ['member_id' => $member->id]);

        return back()->with('success', 'Login created for ' . $this->memberName($member) . ': phone <b>0' . $mobile . '</b>, initial password <b>'
            . e(AccountLogin::defaultPassword()) . '</b> (they choose their own at first login).');
    }

    /** Super admins: every user. Others: users who are members of their churches. */
    private function visibleUsers()
    {
        if (Auth::user()->role === 'ADMIN') {
            return User::query();
        }

        return User::whereHas('member', fn ($m) => $m->whereIn('church_id', app(\App\Services\ChurchScope::class)->ids()));
    }

    private function assertCanManage(User $user): void
    {
        abort_unless($this->visibleUsers()->whereKey($user->id)->exists(), 403, 'This user is not in one of your churches.');
        abort_if($user->role === 'ADMIN' && Auth::user()->role !== 'ADMIN', 403, 'Only a super admin can change a super admin.');
    }

    private function name(User $u): string
    {
        return trim($u->first_name . ' ' . $u->last_name);
    }

    private function memberName(\App\Models\Member $m): string
    {
        return trim($m->first_name . ' ' . $m->last_name);
    }

    public function manageProfile(Request $request)
    {
        $user = User::find($request->id);
        if($user == null)
        {
            abort(404);
        }
        return"";
    }

    public function getEmployees()
    {
        $users = User::orderBy('id','desc')->paginate(10);
      
           return view('admin.employees.employees-registration',['users' => $users]);
   
        
    }
    
    public function updateProdyctStatus(Request $request)
    {
        $endPoint='http://172.16.3.198:30002/api/v2/hmcis/'.$request->status.'/'.$request->id.'';
        $body='';
            $response = EsbClient::SendesbRequest($body,$endPoint);
            $myResponse = json_encode($response);
            $responseArray = json_decode($myResponse, true);
            if ($responseArray && isset($responseArray['status_code']) && $responseArray['status_code'] === 201) 
                {
                    return to_route('products-condtions',['id' => $request->id])->with('success', 'Successfully ');
                }
            else
                {
                    return to_route('products-condtions',['id' => $request->id])->with('success', 'Failed');
                }
    }

   

    public function profile()
    {
        return view('admin.security.profile');
    }

    /** Your Profile > My birthday. */
    public function saveBirthday(Request $request)
    {
        $data = $request->validate(['date_of_birth' => 'required|date|before:today|after:1900-01-01']);
        $member = Auth::user()->member;
        abort_unless($member, 404);
        $member->update(['date_of_birth' => $data['date_of_birth']]);

        return back()->with('success', 'Birthday saved.');
    }

    public function change_password(Request $request)
    {
        $request->validate(['new_password'      => ['min:8','regex:/[a-z]/', 'regex:/[A-Z]/','regex:/[@$!%*#?&]/']]);
        $User = User::find(Auth::user()->id);
        $User->password    = Hash::make($request->new_password);
        $User->is_first_time_pin = false;
        $User->must_change_password = false;
        $User->save();
        Session::flush();
        Auth::logout();
        return redirect('/')->with('success', 'Successfully changed password, Login again');
    }

    public function sendOTP($otp, $authenticatedUser = null)
    {
        $user = $authenticatedUser == null ? Auth::user() : $authenticatedUser;

        $message = "Dear ".ucfirst($user->first_name).", Use OTP ".$otp." to Verify your phone number";
        $result  = app(SmsService::class)->send((string) $user->mobile, $message);

        return $result['success']
            ? array('responseCode' => 'SUCCESS', 'message' => 'SMS Submitted', 'response' => $result)
            : array('responseCode' => 'FAILED', 'message' => $result['message']);
    }

    public function register(Request $request)
    {
        $request->validate(['first_name' => ['required', 'min:3'], 'email' => ['required', 'email','unique:users'],'password' => ['required','min:8','regex:/[a-z]/', 'regex:/[A-Z]/','regex:/[@$!%*#?&]/'], 'mobile' => ['required', 'min:9', 'max:9', 'unique:users']]);
        if(Auth::user()->company_id == 1)
        {
            $company_id=$request->company_id;
        }else
        {
            $company_id=Auth::user()->company_id;
        }           
        $user = User::create(
            [
                'email'         => $request->email,
                'password'      => Hash::make($request->password),
                'emp_id'        => $request->emp_id,
                'branch_id'     => $request->branch_id,
                'title'         => $request->title,
                'first_name'    => $request->first_name,
                'middle_name'   => $request->middle_name,
                'last_name'     => $request->last_name,
                'type'          => $request->type,
                'mobile'        => $request->mobile,
                'id_type'       => $request->id_type,
                'id_number'     => $request->id_number,
                'dob'           => $request->dob,
                'role'          => $request->role,
                'company_id'    => intval($company_id),
                'created_by'    => intval(Auth::user()->id),
            ]);
            return redirect()->route('portal-users')->with('success', 'e-Mkopo User <b>'.strtoupper($request->first_name).' With user name ('.strtoupper($request->username).')</b> Successfully Registered  : ');
    }
    /**
     * Username is the account email OR phone number (members often have no
     * email). Accounts on the shared initial password go straight to the
     * set-password screen.
     */
    public function loginWeb(Request $request)
    {
        $request->validate(['email' => ['required', 'string'], 'password' => ['required']]);

        $user = AccountLogin::findUser($request->email);

        if (!$user || !Hash::check($request->password, $user->password))
        {
            return redirect('/')->withInput($request->only('email'))->with('error', 'Invalid username or Password');
        }

        if ($user->status != 'Active')
        {
            return redirect('/')->with('error', 'Sorry ! You have been deactivated.');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        if ($user->must_change_password)
        {
            return redirect()->route('password.first-change');
        }

        if ($request->password === "Safe@2024!")
        {
            return redirect()->intended(route('security-user-profile'));
        }

        return redirect()->intended(route('home'));
    }

    public function logout(Request $request)
    {
        try
        {
            if(substr(Route::getCurrentRoute()->uri, 3) == "logout")
            {
                Session::flush();
                Auth::logout();
                return redirect('/')->with('error', 'Successfully Logged out');
            }

            $request->user()->currentAccessToken()->delete();
            return response()->json([
                'responseCode'  => 'SUCCESS',
                'message'       => 'Logged Out Successfully',
              ]);
        }
        catch(Exception $e)
        {
            return response()->json([
                'message'       => $e->getMessage(),
                'responseCode'  => 'LOGGED_OUT_EXCEPTION'
              ]);
        }
    }

    public static function resolveIdType($id_type)
    {
        return ($id_type == 1 ? "NIDA" : (($id_type == 2 ? "Voters" : ($id_type == 3 ? "PASSPORT" : ($id_type == 4 ? "DRIVING LICENCE" : ($id_type == 5 ? "ZANID" : ($id_type == 6 ? "TIN" : ($id_type == 7 ? "INCORPORATION CERTIFICATE" : "N/A"))))) )));
    }

    public function howToUse(Request $request)
    {
        return view('guest.how-to-use');
    }

    public function index(Request $request)
    {
        return view('admin.authentication.login');
    }

}
