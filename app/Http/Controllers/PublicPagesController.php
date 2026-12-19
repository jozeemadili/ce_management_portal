<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;

/** Public pages the Play Store needs: privacy policy and account deletion. */
class PublicPagesController extends Controller
{
    /** Contact shown on the pages (super admin can change the 'public_contact' setting). */
    private function contact(): array
    {
        return AppSetting::get('public_contact', [
            'email' => config('mail.from.address'),
            'phone' => null,
            'address' => 'Christ Embassy Tanzania',
        ]);
    }

    public function privacy()
    {
        return view('public.privacy', ['contact' => $this->contact(), 'updated' => '19 December 2026']);
    }

    public function deleteAccount()
    {
        return view('public.delete-account', ['contact' => $this->contact()]);
    }
}
