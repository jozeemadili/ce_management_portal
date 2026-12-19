<?php

namespace App\Console\Commands;

use App\Models\Church;
use App\Models\Member;
use App\Models\User;
use App\Services\AccountLogin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Login for Google Play's app reviewers: an ordinary member account with a
 * random password (shown once, in this terminal only) that does not have to
 * be changed on first login. The member record has no phone number so it
 * never receives church SMS.
 *
 *   php artisan play:reviewer-account 0712345678 --church=2
 *   php artisan play:reviewer-account 0712345678            (new password)
 *   php artisan play:reviewer-account 0712345678 --remove
 */
class PlayReviewerAccount extends Command
{
    protected $signature = 'play:reviewer-account
        {mobile : Phone number to log in with (use a number the church controls)}
        {--church= : Church id the reviewer belongs to (default: the first church)}
        {--remove : Delete the reviewer account}';

    protected $description = 'Create or reset the Google Play reviewer login';

    private const FIRST_NAME = 'Play';
    private const LAST_NAME = 'Reviewer';

    public function handle(): int
    {
        $mobile = AccountLogin::normaliseMobile($this->argument('mobile'));
        if (!$mobile) {
            $this->error('Not a valid phone number.');

            return self::FAILURE;
        }

        $user = User::where('mobile', $mobile)->first();

        $memberWithNumber = Member::where(fn ($q) => $q->where('phone', '0' . $mobile)->orWhere('phone', (string) $mobile)
                ->orWhereHas('phones', fn ($p) => $p->where('phone', '0' . $mobile)))
            ->where(fn ($q) => $user ? $q->where('user_id', '!=', $user->id)->orWhereNull('user_id') : $q)
            ->first();
        if ($memberWithNumber) {
            $this->error('That number is on the profile of ' . trim($memberWithNumber->first_name . ' ' . $memberWithNumber->last_name) . '. Use another number.');

            return self::FAILURE;
        }

        if ($user && ($user->first_name !== self::FIRST_NAME || $user->last_name !== self::LAST_NAME)) {
            $this->error('That number already belongs to ' . trim($user->first_name . ' ' . $user->last_name) . '. Use another number.');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            if (!$user) {
                $this->info('No reviewer account with that number.');

                return self::SUCCESS;
            }
            DB::transaction(function () use ($user) {
                Member::where('user_id', $user->id)->delete();
                $user->tokens()->delete();
                $user->delete();
            });
            $this->info('Reviewer account removed.');

            return self::SUCCESS;
        }

        $existingChurchId = $user ? Member::where('user_id', $user->id)->value('church_id') : null;
        $church = $this->option('church')
            ? Church::find($this->option('church'))
            : ($existingChurchId ? Church::find($existingChurchId) : Church::orderBy('id')->first());
        if (!$church) {
            $this->error('Church not found.');

            return self::FAILURE;
        }

        $password = Str::random(6) . random_int(10, 99) . 'a';

        DB::transaction(function () use (&$user, $mobile, $church, $password) {
            if (!$user) {
                $user = User::create([
                    'first_name' => self::FIRST_NAME,
                    'last_name' => self::LAST_NAME,
                    'mobile' => $mobile,
                    'password' => Hash::make($password),
                    'must_change_password' => false,
                    'status' => 'Active',
                    'company_id' => 1,
                ]);
            } else {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'must_change_password' => false,
                    'status' => 'Active',
                ])->save();
            }

            Member::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'church_id' => $church->id,
                    'member_type' => 'member',
                    'first_name' => self::FIRST_NAME,
                    'last_name' => self::LAST_NAME,
                    'phone' => null,
                ]
            );
        });

        $this->info('Google Play reviewer login (' . $church->name . '):');
        $this->line('  Username: 0' . $mobile);
        $this->line('  Password: ' . $password);
        $this->warn('Type these into Play Console > App content > Sign in details. They are not stored anywhere else.');

        return self::SUCCESS;
    }
}
