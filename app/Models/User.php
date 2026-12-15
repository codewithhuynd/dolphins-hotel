<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable implements MustVerifyEmailContract
{
    use HasFactory, MustVerifyEmailTrait, Notifiable, Prunable;

    public const UNVERIFIED_LIFETIME_HOURS = 24;

    protected $fillable = [
        'full_name',
        'email',
        'password',
        'phone',
        'birthday',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'locked_at' => 'datetime',
            'birthday' => 'date',
            'password' => 'hashed',
        ];
    }

    public function prunable(): Builder
    {
        return static::query()
            ->where('role', UserRole::Guest->value)
            ->whereNull('email_verified_at')
            ->where('created_at', '<=', now()->subHours(self::UNVERIFIED_LIFETIME_HOURS))
            ->doesntHave('bookings');
    }

    protected function pruning(): void
    {
        $this->notifications()->delete();
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function isHost(): bool
    {
        return $this->role === UserRole::Host->value;
    }

    public function isReceptionist(): bool
    {
        return $this->role === UserRole::Receptionist->value;
    }

    public function isGuest(): bool
    {
        return $this->role === UserRole::Guest->value;
    }

    public function isStaff(): bool
    {
        return in_array($this->role, UserRole::staffValues(), true);
    }

    protected static function booted(): void
    {
        static::deleted(function (User $user): void {
            if ($user->avatar_path) {
                Storage::disk('public')->delete($user->avatar_path);
            }
        });
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? asset('storage/'.$this->avatar_path) : null;
    }

    public function initial(): string
    {
        return mb_strtoupper(mb_substr(trim((string) $this->full_name) ?: '?', 0, 1));
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function isPendingInvitation(): bool
    {
        return $this->isStaff() && ! $this->hasVerifiedEmail();
    }

    public function deletionBlockReason(?int $bookingsCount = null): ?string
    {
        if ($this->isHost()) {
            return 'Không thể xoá tài khoản chủ khách sạn.';
        }

        if ($this->isStaff() && ! $this->isPendingInvitation()) {
            return 'Nhân viên đã kích hoạt tài khoản chỉ có thể khoá, không xoá.';
        }

        $bookingsCount ??= $this->bookings()->withTrashed()->count();

        if ($bookingsCount > 0) {
            return 'Khách đã có lịch sử đặt phòng nên chỉ có thể khoá, không xoá.';
        }

        return null;
    }

    public function homeRouteName(): string
    {
        return match ($this->role) {
            UserRole::Host->value => 'host.dashboard',
            UserRole::Receptionist->value => 'host.bookings.index',
            default => 'home',
        };
    }

    public function roleLabel(): string
    {
        return UserRole::labelOf($this->role);
    }
}
