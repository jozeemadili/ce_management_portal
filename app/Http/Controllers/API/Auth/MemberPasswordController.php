<?php

namespace App\Http\Controllers\API\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountLogin;
use App\Services\PasswordResetCodes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Web password screens for members:
 *  - first login with the shared initial password -> must choose a new one
 *  - forgot password -> enter the account email; if it matches an account,
 *    choose a new password (no email is sent - most members have no
 *    working email, so the portal cannot send reset links)
 */
class MemberPasswordController extends Controller
{
    /** Minutes a matched email may be used to set a new password. */
    private const RESET_WINDOW_MINUTES = 10;

    public function showFirstChange()
    {
        if (!Auth::user()->must_change_password) {
            return redirect()->route('home');
        }

        return view('admin.authentication.password', [
            'mode' => 'first-change',
            'title' => 'Set Your Password',
            'intro' => 'Welcome, ' . ucfirst(Auth::user()->first_name) . '! You logged in with the initial password. Choose your own password to continue.',
            'action' => route('password.first-change.save'),
            'button' => 'Save Password',
        ]);
    }

    public function saveFirstChange(Request $request)
    {
        $request->validate(['password' => AccountLogin::newPasswordRules()]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($request->password),
            'must_change_password' => false,
            'is_first_time_pin' => false,
        ])->save();

        $request->session()->regenerate();

        return redirect()->route('home')->with('success', 'Your password has been set.');
    }

    public function showForgot()
    {
        return view('admin.authentication.password', [
            'mode' => 'forgot',
            'title' => 'Forgot Password',
            'intro' => 'Enter your phone number or email. We will send a code by SMS to the phone on your account.',
            'action' => route('password.forgot.check'),
            'button' => 'Send code',
        ]);
    }

    /** Step 1: find the account (phone or email) and text it a 6-digit code. */
    public function checkForgot(Request $request, PasswordResetCodes $codes)
    {
        $request->validate(['login' => 'required|string|max:150']);

        $result = $codes->start($request->login);
        if (!$result['ok']) {
            return back()->withInput()->with('error', $result['message']);
        }

        $request->session()->put('password_reset', [
            'user_id' => $result['user']->id,
            'masked_phone' => $result['masked_phone'],
            'login' => $request->login,
            'expires_at' => now()->addMinutes(self::RESET_WINDOW_MINUTES)->timestamp,
        ]);

        return redirect()->route('password.reset')->with('info', $result['message']);
    }

    /** Sends the code again (after a short wait). */
    public function resendCode(Request $request, PasswordResetCodes $codes)
    {
        $pending = $request->session()->get('password_reset');
        if (!$pending || !$this->pendingResetUserId($request)) {
            return redirect()->route('password.forgot')->with('error', 'Please enter your phone number or email again.');
        }

        $result = $codes->start($pending['login'] ?? '');

        return redirect()->route('password.reset')->with($result['ok'] ? 'info' : 'error', $result['message']);
    }

    public function showReset(Request $request)
    {
        if (!$this->pendingResetUserId($request)) {
            return redirect()->route('password.forgot')->with('error', 'Please enter your phone number or email again.');
        }

        return view('admin.authentication.password', [
            'mode' => 'reset',
            'title' => 'Choose a New Password',
            'intro' => 'Enter the 6-digit code we sent by SMS to ' . ($request->session()->get('password_reset.masked_phone') ?? 'your phone') . ', then your new password twice.',
            'action' => route('password.reset.save'),
            'button' => 'Update Password',
        ]);
    }

    /** Step 2: the code from the SMS and the new password. */
    public function saveReset(Request $request, PasswordResetCodes $codes)
    {
        $userId = $this->pendingResetUserId($request);

        if (!$userId) {
            return redirect()->route('password.forgot')->with('error', 'That took too long - please enter your phone number or email again.');
        }

        $request->validate([
            'code' => 'required|string|max:10',
            'password' => AccountLogin::newPasswordRules(),
        ]);

        $result = $codes->complete(User::whereKey($userId)->firstOrFail(), $request->code, $request->password);
        if (!$result['ok']) {
            return back()->with('error', $result['message']);
        }

        $request->session()->forget('password_reset');

        return redirect()->route('login')->with('success', $result['message']);
    }

    private function pendingResetUserId(Request $request): ?int
    {
        $pending = $request->session()->get('password_reset');

        if (!$pending || ($pending['expires_at'] ?? 0) < now()->timestamp) {
            $request->session()->forget('password_reset');

            return null;
        }

        return (int) $pending['user_id'];
    }
}
