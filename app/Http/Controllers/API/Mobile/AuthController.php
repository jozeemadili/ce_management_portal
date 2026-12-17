<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * Same rules as the web login (PortalUsersController::loginWeb) - email
     * or phone number + password, status must be Active - but stateless:
     * issues a Sanctum token. "login" is the new field; "email" is still
     * accepted from older app versions (it may hold a phone number too).
     * user.must_change_password tells the app to show the set-password
     * screen; other endpoints answer 403 until that's done.
     */
    public function login(Request $request)
    {
        $request->validate([
            'login' => ['required_without:email', 'nullable', 'string'],
            'email' => ['required_without:login', 'nullable', 'string'],
            'password' => ['required'],
        ]);

        $user = AccountLogin::findUser($request->input('login') ?? $request->input('email'));

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Invalid email/phone or password.'], 401);
        }

        if ($user->status !== 'Active') {
            return response()->json(['message' => 'Your account has been deactivated.'], 403);
        }

        $token = $user->createToken('flutter')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    /**
     * Set a new password. On first login (must_change_password) the current
     * password is not asked again; otherwise it is required.
     */
    public function changePassword(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'current_password' => [$user->must_change_password ? 'nullable' : 'required', 'string'],
            'password' => AccountLogin::newPasswordRules(),
        ]);

        if (!$user->must_change_password && !Hash::check($request->current_password, $user->password)) {
            return response()->json(['message' => 'Current password is incorrect.', 'errors' => ['current_password' => ['Current password is incorrect.']]], 422);
        }

        $user->forceFill([
            'password' => Hash::make($request->password),
            'must_change_password' => false,
            'is_first_time_pin' => false,
        ])->save();

        return response()->json(['message' => 'Password updated.', 'user' => $this->userPayload($user->fresh())]);
    }

    /**
     * Forgot password, step 1: if the email belongs to an active account,
     * return a one-time reset token valid for 10 minutes (no email is sent -
     * most members have no working email).
     */
    /**
     * Forgot password, step 1: phone number (main or extra) or email; a
     * 6-digit code is sent by SMS to the account's phone.
     * Body: login (or email, from older app versions).
     */
    public function forgotPassword(Request $request, \App\Services\PasswordResetCodes $codes)
    {
        $login = $request->input('login', $request->input('email'));
        $request->merge(['login' => $login])->validate(['login' => 'required|string|max:150']);

        $result = $codes->start($login);
        if (!$result['ok']) {
            return response()->json(['message' => $result['message']], 422);
        }

        return response()->json([
            'message' => $result['message'],
            'masked_phone' => $result['masked_phone'],
            'expires_in' => \App\Services\PasswordResetCodes::MINUTES * 60,
        ]);
    }

    /**
     * Forgot password, step 2: the same login, the code from the SMS and
     * the new password (password + password_confirmation).
     */
    public function resetPassword(Request $request, \App\Services\PasswordResetCodes $codes)
    {
        $request->merge(['login' => $request->input('login', $request->input('email'))]);
        $request->validate([
            'login' => 'required|string|max:150',
            'code' => 'required|string|max:10',
            'password' => AccountLogin::newPasswordRules(),
        ]);

        $user = AccountLogin::findUser($request->login);
        if (!$user) {
            return response()->json(['message' => 'No account was found with that phone number or email.'], 422);
        }

        $result = $codes->complete($user, $request->code, $request->password);

        return response()->json(['message' => $result['message']], $result['ok'] ? 200 : 422);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request)
    {
        return response()->json($this->userPayload($request->user()));
    }

    /** PUT /me/birthday - the member sets their own date of birth. */
    public function saveBirthday(Request $request)
    {
        $data = $request->validate(['date_of_birth' => 'required|date|before:today|after:1900-01-01']);
        $member = $request->user()->member;
        abort_unless($member, 404, 'Your account is not linked to a church member.');
        $member->update(['date_of_birth' => $data['date_of_birth']]);

        return response()->json(['message' => 'Birthday saved.'] + $this->userPayload($request->user()->fresh()));
    }

    private function userPayload(User $user): array
    {
        $member = $user->member;

        return [
            'id' => $user->id,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'role' => $user->role,
            'must_change_password' => (bool) $user->must_change_password,
            // Menus given under Security & Settings > Access Control (ADMIN: all).
            // The app shows only the screens these cover; the API enforces them too.
            'menus' => app(\App\Services\MenuAccess::class)->keys($user),
            // Cell leaders / assistants get "My Cell Report".
            'leads_cells' => app(\App\Services\CellReports::class)->cellsLedBy($user)->isNotEmpty(),
            'teaches_classes' => app(\App\Services\BibleClasses::class)->taughtBy($user)->isNotEmpty(),
            'member' => $member ? [
                'id' => $member->id,
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'phone' => $member->phone,
                'kingschat_username' => $member->kingschat_username,
                'date_of_birth' => optional($member->date_of_birth)->toDateString(),
                'church_id' => $member->church_id,
                'church' => optional($member->church)->name,
                'phones' => $member->phones()->orderBy('id')->pluck('phone'),
            ] : null,
        ];
    }
}
