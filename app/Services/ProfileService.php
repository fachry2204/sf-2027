<?php

namespace App\Services;

use App\Models\User\Profile;
use Illuminate\Support\Facades\DB;

class ProfileService
{
    /**
     * Apply the shared profile field set (and registration-type side effects).
     *
     * Used by the customer's self-edit and the admin's edit screen so the two
     * never drift apart.
     */
    public function applyProfileData(Profile $profile, array $data, string $registrationType): void
    {
        DB::transaction(function () use ($profile, $data, $registrationType) {
            $profile->update([
                'firstname'         => $data['firstname'] ?? null,
                'lastname'          => $data['lastname'] ?? null,
                'phone'             => preg_replace('/\D/', '', $data['phone'] ?? ''),
                'ktp_num'           => $data['ktp_num'] ?? null,
                'companyname'       => isset($data['companyname']) ? strtoupper($data['companyname']) : null,
                'address1'          => $data['address1'] ?? null,
                'address2'          => $data['address2'] ?? null,
                'city'              => $data['city'] ?? null,
                'state'             => $data['state'] ?? null,
                'provinceid'        => $data['provinceid'] ?? null,
                'cityid'            => $data['cityid'] ?? null,
                'districtid'        => $data['districtid'] ?? null,
                'villageid'         => $data['villageid'] ?? null,
                'zip'               => $data['zip'] ?? null,
                'country'           => $data['country'] ?? null,
                'bankname'          => $data['bankname'] ?? null,
                'bankbranch'        => $data['bankbranch'] ?? null,
                'accountname'       => $data['accountname'] ?? null,
                'accountnumber'     => $data['accountnumber'] ?? null,
                'nibcompany_num'    => $data['nibcompany_num'] ?? null,
                'npwpcompany_num'   => $data['npwpcompany_num'] ?? null,
                'npwppersonal_num'  => $data['npwppersonal_num'] ?? null,
                'position'          => $data['position'] ?? null,
            ]);

            $isCompany = $registrationType == 'company' ? 1 : 0;
            $profile->is_company = $isCompany;
            if (! $isCompany) {
                $profile->companyname = null;
            }
            if ($isCompany) {
                // Company profiles cannot be publishers.
                $profile->feature_publishing = 0;
            }
            $profile->save();
        });
    }
}