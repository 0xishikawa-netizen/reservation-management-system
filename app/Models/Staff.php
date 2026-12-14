<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Security\PiiHasher;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Staff extends Model
{
    use HasFactory;

    // 未使用のマスタだけ論理削除できる（MasterDeletionService）。管理者が「削除済み」から復元できる。
    use SoftDeletes;

    protected $table = 'staff';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'display_name',
        'color',
        'is_bookable',
        'sort_order',
        'phone',
        'phone_verified_at',
    ];

    /** @var list<string> */
    protected $hidden = ['phone', 'phone_hmac'];

    protected static function booted(): void
    {
        // 検索用の平文を保存せず、正規化した値の HMAC で完全一致検索を行う。
        static::saving(function (self $staff): void {
            if (! $staff->isDirty('phone')) {
                return;
            }

            $staff->phone_hmac = PiiHasher::phoneHmac($staff->phone);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<StaffShift, $this> */
    /** 担当できるメニュー。service_staff の対応関係はスタッフ側からも設定できる。 */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'service_staff', 'staff_id', 'service_id', 'user_id', 'id');
    }

    /** 保有資格。 */
    public function qualifications(): BelongsToMany
    {
        return $this->belongsToMany(Qualification::class, 'qualification_staff', 'staff_id', 'qualification_id', 'user_id', 'id')->withTimestamps();
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(StaffShift::class, 'staff_id', 'user_id');
    }

    /** @return HasMany<StaffShiftTemplate, $this> */
    public function shiftTemplates(): HasMany
    {
        return $this->hasMany(StaffShiftTemplate::class, 'staff_id', 'user_id');
    }

    /** @return HasMany<StaffShiftException, $this> */
    public function shiftExceptions(): HasMany
    {
        return $this->hasMany(StaffShiftException::class, 'staff_id', 'user_id');
    }

    /** @return HasMany<StaffEmploymentPeriod, $this> */
    public function employmentPeriods(): HasMany
    {
        return $this->hasMany(StaffEmploymentPeriod::class, 'staff_id', 'user_id');
    }

    /** @return HasMany<Visit, $this> */
    public function primaryVisits(): HasMany
    {
        return $this->hasMany(Visit::class, 'primary_staff_id', 'user_id');
    }

    /** @return HasMany<VisitTreatmentStaff, $this> */
    public function treatmentAssignments(): HasMany
    {
        return $this->hasMany(VisitTreatmentStaff::class, 'staff_id', 'user_id');
    }

    /** @return HasMany<StaffRevenueAllocation, $this> */
    public function revenueAllocations(): HasMany
    {
        return $this->hasMany(StaffRevenueAllocation::class, 'staff_id', 'user_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_bookable' => 'boolean',
            'phone' => 'encrypted',
            'phone_verified_at' => 'datetime',
        ];
    }
}
