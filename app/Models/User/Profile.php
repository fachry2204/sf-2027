<?php

namespace App\Models\User;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

use Illuminate\Support\Facades\DB;

use App\Models\Contract;
use App\Models\File;
use App\Models\Publishing\Publishing;
use App\Models\Publishing\Songwriter;
use App\Models\Release;
use App\Models\Track;

class Profile extends Model
{
    /** Month (Y-m-d) from which the next change of aggregator_rate applies; this month when not given. */
    public ?string $rateEffectiveFrom = null;

    /** Every change of the aggregator share is remembered with the month it starts from. */
    protected static function booted(): void
    {
        static::updating(function (Profile $profile) {
            $old = $profile->getOriginal('aggregator_rate');
            if (! $profile->isDirty('aggregator_rate') || $old === null || $profile->aggregator_rate === null) {
                return;
            }

            $history = fn () => DB::table('profile_rate_history')->where('profileid', $profile->id);
            if (! $history()->exists()) {
                $history()->insert(['profileid' => $profile->id, 'aggregator_rate' => $old, 'effective_from' => '2000-01-01', 'created_at' => now(), 'updated_at' => now()]);
            }
            $from = $profile->rateEffectiveFrom ?? now()->startOfMonth()->toDateString();
            $history()->where('effective_from', '>=', $from)->delete();
            $history()->insert(['profileid' => $profile->id, 'aggregator_rate' => $profile->aggregator_rate, 'effective_from' => $from, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** The aggregator share that applied in a reporting month. */
    public function aggregatorRateFor($month)
    {
        $this->rateHistory ??= DB::table('profile_rate_history')->where('profileid', $this->id)
            ->orderByDesc('effective_from')->get(['aggregator_rate', 'effective_from']);
        $month = substr((string) $month, 0, 10);
        $row = $this->rateHistory->first(fn ($r) => substr($r->effective_from, 0, 10) <= $month);

        return $row ? $row->aggregator_rate : $this->aggregator_rate;
    }

    private $rateHistory = null;

    protected $table = 'user_profiles';

    protected $fillable = [
        'old_id',
        'firstname',
        'lastname',
        'phone',

        'is_company',
        'companyname',
        'position',

        'address1',
        'address2',

        'city',
        'state',
        'provinceid',
        'cityid',
        'districtid',
        'villageid',
        
        'zip',
        'country',

        'bankname',
        'bankbranch',
        'accountname',
        'accountnumber',

        'feature_aggregator',
        'feature_publishing',
        'feature_mcn',

        'dir_root',
        'dir_identity',
        'dir_aggregator',
        'dir_publishing',
        'dir_mcn',
        'dir_release',

        'ktp_num',
        'npwppersonal_num',
        'nibcompany_num',
        'npwpcompany_num',

        'aggregator_rate',
        'mcn_rate',
        'publishing_rate',
        'sync_license_type',

        'status',
        'reason',
        'revision_items',
        'delete_by',
    ];

    protected $appends = ['full_name', 'full_address'];

    protected $casts = [
        'revision_items' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'userid');
    }

    public function releases(): HasMany
    {
        return $this->hasMany(Release::class, 'profileid', 'id');
    }

    public function tracks(): HasMany
    {
        return $this->hasMany(Track::class, 'profileid', 'id');
    }

    public function identities()
    {
        return $this->morphMany(File::class, 'owner');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'profileid', 'id');
    }

    public function aggregator_contracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'profileid', 'id')->where('type', 'aggregator');
    }

    public function publishing_contracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'profileid', 'id')->where('type', 'publishing');
    }

    public function mcn_contracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'profileid', 'id')->where('type', 'mcn');
    }

    public function publishings(): HasMany
    {
        return $this->hasMany(Publishing::class, 'profileid', 'id');
    }
    
    public function songwriters(): HasMany
    {
        return $this->hasMany(Songwriter::class, 'profileid', 'id');
    }

    /** A new publishing request needs the feature on and a personal (non-company) profile. */
    public function canRequestPublishing(): bool
    {
        return (bool) $this->feature_publishing && ! $this->is_company;
    }

    /**
     * KTP/NPWP/NIB numbers already registered, as field => [message].
     * One number, one account, whatever the account type.
     */
    public static function identityDuplicates(string $type, ?string $ktp, ?string $npwp, ?string $nib = null): array
    {
        $company = $type === 'company';
        $errors = [];

        // Empty and placeholder values (000...) exist in old data and identify nobody.
        $digits = function (?string $value): ?string {
            $number = preg_replace('/\D/', '', (string) $value);

            return $number === '' || preg_match('/^(\d)\1*$/', $number) ? null : $number;
        };
        $same = fn (string $column) => "REPLACE(REPLACE(REPLACE($column, '.', ''), '-', ''), ' ', '') = ?";
        $message = fn (string $name, bool $isCompany) => ["Tidak bisa mendaftar: nomor $name ini sudah pernah mendaftar akun sebagai " . ($isCompany ? 'Perusahaan' : 'Personal') . '.'];

        foreach (['ktp_num' => ['KTP', $ktp], 'nibcompany_num' => ['NIB', $company ? $nib : null]] as $column => [$name, $value]) {
            if (($number = $digits($value)) && ($owner = static::whereRaw($same($column), [$number])->first(['is_company']))) {
                $errors[$column] = $message($name, (bool) $owner->is_company);
            }
        }

        if ($number = $digits($npwp)) {
            $owner = static::where(fn ($query) => $query
                ->whereRaw($same('npwppersonal_num'), [$number])
                ->orWhereRaw($same('npwpcompany_num'), [$number]))
                ->first(['is_company']);

            if ($owner) {
                $errors[$company ? 'npwpcompany_num' : 'npwppersonal_num'] = $message('NPWP', (bool) $owner->is_company);
            }
        }

        return $errors;
    }

    public function getFullNameAttribute(): string
    {
        if($this->lastname) {
            return $this->firstname . ' ' . $this->lastname;
        }

        return $this->firstname;
    }

    public function getFullAddressAttribute(): string
    {
        // Generate clean address
        $imploded = $values = [];

        // Get address 1 and 2
        $address = isset($this->address2) ? $this->address1 . ', ' . $this->address2 : $this->address1;

        // If country is Indonesia and provinceid is set (using new address format)
        if($this->country == 'ID' && $this->provinceid) {
            $values = [$address, $this->kelurahan, $this->kecamatan, $this->kota, $this->provinsi, $this->zip, $this->country_name];
        }
        else {
            $values = [$address, $this->city, $this->state, $this->zip, $this->country_name];
        }

        foreach($values as $value) {
            if($value && trim($value) !== '' && trim($value) !== '-') {
                $imploded[] = $value;
            }
        }

        // Old address format
        return implode(', ', $imploded);
    }

    public function getCountryNameAttribute()
    {
        if($this->country) {
            return \Monarobase\CountryList\CountryListFacade::getOne($this->country);
        }

        return null;
    }

    public function getKelurahanAttribute()
    {
        if($this->villageid) {
            return DB::table('wilayah')->where('kode',$this->villageid)->get()->first()->nama;
        }
    }

    public function getKecamatanAttribute()
    {
        if($this->districtid) {
            return DB::table('wilayah')->where('kode',$this->districtid)->get()->first()->nama;
        }
    }

    public function getKotaAttribute()
    {
        if($this->cityid) {
            return DB::table('wilayah')->where('kode',$this->cityid)->get()->first()->nama;
        }
    }

    public function getProvinsiAttribute()
    {
        if($this->provinceid) {
            return DB::table('wilayah')->where('kode',$this->provinceid)->get()->first()->nama;
        }
    }

    public function delete()
    {
        // Contracts are CASCADE deleted by database FK
        // Publishings & Songwriters are CASCADE deleted by database FK

        // Delete releases (also deletes their files via Release.delete())
        foreach ($this->releases as $release) {
            $release->delete();
        }

        // Delete tracks (also deletes their files via Track.delete())
        foreach ($this->tracks as $track) {
            $track->delete();
        }

        // Delete identities (files)
        foreach ($this->identities as $identity) {
            $identity->delete();
        }

        return parent::delete();
    }
}
