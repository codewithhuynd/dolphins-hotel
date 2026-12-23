<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\RoomStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property \Illuminate\Support\Carbon $check_in_date
 * @property \Illuminate\Support\Carbon $check_out_date
 * @property \Illuminate\Support\Carbon|null $original_check_out_date
 */
class Booking extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const SOURCE_ONLINE = 'online';

    public const SOURCE_WALK_IN = 'walk_in';

    protected $fillable = [
        'booking_code',
        'user_id',
        'source',
        'created_by_user_id',
        'room_type_id',
        'room_id',
        'check_in_date',
        'check_out_date',
        'original_check_out_date',
        'guest_count',
        'contact_name',
        'contact_phone',
        'contact_email',
        'room_price',
        'total_price',
        'extra_charges_total',
        'deposit_amount',
        'note',
        'status',
        'booked_at',
        'confirmed_at',
        'confirmed_by_user_id',
        'assigned_at',
        'assigned_by_user_id',
        'checked_in_at',
        'checked_in_by_user_id',
        'checked_out_at',
        'checked_out_by_user_id',
    ];

    protected $casts = [
        'check_in_date' => 'date',
        'check_out_date' => 'date',
        'original_check_out_date' => 'date',
        'booked_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'assigned_at' => 'datetime',
        'checked_in_at' => 'datetime',
        'checked_out_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Đơn luôn thuộc một loại phòng: nếu tạo kèm phòng cụ thể mà thiếu room_type_id thì lấy theo phòng.
        static::creating(function (Booking $booking) {
            if (! $booking->room_type_id && $booking->room_id) {
                $booking->room_type_id = Room::withTrashed()->whereKey($booking->room_id)->value('room_type_id');
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function confirmedBy()
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function roomType()
    {
        return $this->belongsTo(RoomType::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    /** Khoản cọc duy nhất của đơn. */
    public function depositPayment()
    {
        return $this->hasOne(Payment::class);
    }

    public function transactions()
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function cancellation()
    {
        return $this->hasOne(BookingCancellation::class);
    }

    public function review()
    {
        return $this->hasOne(Review::class);
    }

    public function charges()
    {
        return $this->hasMany(BookingCharge::class)->oldest('id');
    }

    public function checkedOutBy()
    {
        return $this->belongsTo(User::class, 'checked_out_by_user_id');
    }

    public function scopeOverlapping(Builder $query, string $checkIn, string $checkOut): Builder
    {
        return $query->where('status', '!=', BookingStatus::Cancelled->value)
            ->whereDate('check_in_date', '<', $checkOut)
            ->whereDate('check_out_date', '>', $checkIn);
    }

    public function scopeOverdueStay(Builder $query): Builder
    {
        return $query->where('status', BookingStatus::CheckedIn->value)
            ->whereDate('check_out_date', '<', today());
    }

    /** Đơn đang giữ chỗ chờ thanh toán cọc (chưa quá hạn). */
    public function scopeHoldingForDeposit(Builder $query): Builder
    {
        return $query->where('status', BookingStatus::AwaitingDeposit->value)
            ->whereHas('depositPayment', fn (Builder $payment) => $payment
                ->where('status', PaymentStatus::Unpaid->value)
                ->where('deposit_deadline', '>', now()));
    }

    public function isOverdueStay(): bool
    {
        return $this->hasStatus(BookingStatus::CheckedIn) && $this->check_out_date->lt(today());
    }

    public function leftEarly(): bool
    {
        return $this->original_check_out_date !== null;
    }

    public static function generateCode(): string
    {
        do {
            $code = 'BK-'.strtoupper(Str::random(8));
        } while (static::withTrashed()->where('booking_code', $code)->exists());

        return $code;
    }

    public function hasStatus(BookingStatus ...$statuses): bool
    {
        foreach ($statuses as $status) {
            if ($this->status === $status->value) {
                return true;
            }
        }

        return false;
    }

    public function canBeReviewed(): bool
    {
        return in_array($this->status, BookingStatus::reviewableValues(), true);
    }

    public function daysUntilCheckIn(): int
    {
        return (int) today()->diffInDays($this->check_in_date, false);
    }

    public function cancellationBlockReason(): ?string
    {
        return match ($this->status) {
            BookingStatus::Cancelled->value => 'Đặt phòng '.$this->booking_code.' đã được hủy trước đó.',
            BookingStatus::CheckedIn->value => 'Không thể hủy: khách đang trong thời gian lưu trú.',
            BookingStatus::Completed->value => 'Không thể hủy: đặt phòng đã hoàn tất (khách đã trả phòng).',
            default => null,
        };
    }

    public function transferredAmount(): float
    {
        return $this->paidAmount();
    }

    public function cancellationSettlement(bool $byHotel): array
    {
        $transferred = $this->transferredAmount();
        $late = ! $byHotel && $this->daysUntilCheckIn() < (int) config('hotel.free_cancellation_days', 3);
        $forfeited = $late ? min($transferred, (float) $this->deposit_amount) : 0.0;

        return [
            'transferred' => $transferred,
            'refund' => round($transferred - $forfeited, 2),
            'forfeited' => $forfeited,
            'late' => $late,
        ];
    }

    public function isWalkIn(): bool
    {
        return $this->source === self::SOURCE_WALK_IN;
    }

    public function customerName(): string
    {
        return $this->user?->full_name ?? $this->contact_name;
    }

    public function assignedBy()
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    public function roomAssignments()
    {
        return $this->hasMany(RoomAssignment::class)->latest('assigned_at')->latest('id');
    }

    public function assignmentStatusLabel(): string
    {
        if (in_array($this->status, [BookingStatus::CheckedIn->value, BookingStatus::Completed->value], true)) {
            return 'Đã nhận phòng';
        }

        return $this->assigned_at ? 'Đã phân phòng' : 'Chưa phân phòng';
    }

    public function roomTypeLabel(): string
    {
        return $this->roomType?->name ?? '—';
    }

    public function roomLabel(): string
    {
        return $this->room?->room_code ?? 'Chưa xếp phòng';
    }

    public function assignmentBlockReason(): ?string
    {
        return match ($this->status) {
            BookingStatus::Cancelled->value => 'Đặt phòng '.$this->booking_code.' đã bị hủy, không thể phân phòng.',
            BookingStatus::AwaitingDeposit->value => 'Đặt phòng '.$this->booking_code.' chưa thanh toán cọc, chưa thể xếp phòng.',
            BookingStatus::Completed->value => 'Đặt phòng '.$this->booking_code.' đã hoàn tất, không thể phân phòng.',
            BookingStatus::CheckedIn->value => 'Khách của đặt phòng '.$this->booking_code.' đã nhận phòng, không thể phân lại phòng.',
            default => null,
        };
    }

    /**
     * QĐ10 - Phòng có xếp được cho đặt phòng này không (null = phù hợp).
     *
     * - Chỉ xếp cho đơn đã xác nhận (đã đặt cọc), đúng loại phòng khách đặt.
     * - Không xếp phòng đang bảo trì.
     * - Không trùng thời gian với đơn khác đã được xếp vào phòng đó (chuẩn nửa mở [nhận, trả)).
     * - Phòng "Đang dọn" vẫn xếp được (kể cả nhận phòng hôm nay) vì sẽ dọn xong trước giờ nhận phòng.
     * - Phòng "Có khách" chỉ xếp được khi khách hiện tại trả phòng trước ngày nhận phòng của đơn này.
     */
    public function roomAssignmentProblem(Room $room): ?string
    {
        if ($reason = $this->assignmentBlockReason()) {
            return $reason;
        }

        $code = 'Phòng '.$room->room_code;

        if ((int) $room->room_type_id !== (int) $this->room_type_id) {
            return $code.' thuộc loại '.$room->room_name.', không đúng loại '.$this->roomTypeLabel().' khách đã đặt.';
        }

        if ($room->status === RoomStatus::Maintenance->value) {
            return $code.' đang bảo trì, không thể phân bổ cho khách.';
        }

        $conflict = $room->bookings()
            ->overlapping($this->check_in_date->toDateString(), $this->check_out_date->toDateString())
            ->whereKeyNot($this->id)
            ->orderBy('check_in_date')
            ->first();

        if ($conflict) {
            return $code.' đã có đặt phòng '.$conflict->booking_code.' trùng thời gian ('
                .$conflict->check_in_date->format('d/m/Y').' - '.$conflict->check_out_date->format('d/m/Y').'). Vui lòng chọn phòng khác.';
        }

        if ($room->status === RoomStatus::Occupied->value) {
            $current = $room->bookings()
                ->where('status', BookingStatus::CheckedIn->value)
                ->whereKeyNot($this->id)
                ->orderByDesc('check_out_date')
                ->first();

            if (! $current && ! $this->check_in_date->isFuture()) {
                return $code.' đang có khách, chưa sẵn sàng đón khách nhận phòng hôm nay.';
            }

            if ($current && $current->check_out_date->lt(today()) && ! $this->check_in_date->isFuture()) {
                return $code.' đang có khách của đặt phòng '.$current->booking_code.' ở quá hạn trả phòng ('
                    .$current->check_out_date->format('d/m/Y').'), chưa thể đón khách nhận phòng hôm nay.';
            }
        }

        return null;
    }

    public function checkedInBy()
    {
        return $this->belongsTo(User::class, 'checked_in_by_user_id');
    }

    public function stayGuests()
    {
        return $this->hasMany(StayGuest::class)->orderByDesc('is_primary')->orderBy('id');
    }

    public function primaryStayGuest()
    {
        return $this->hasOne(StayGuest::class)->where('is_primary', true);
    }

    public function stayInfoLogs()
    {
        return $this->hasMany(StayInfoLog::class)->latest('changed_at')->latest('id');
    }

    public function stayInfoUpdateBlockReason(): ?string
    {
        return match ($this->status) {
            BookingStatus::CheckedIn->value => null,
            BookingStatus::Completed->value => 'Khách của đặt phòng '.$this->booking_code.' đã trả phòng. Thông tin lưu trú chỉ được xem, không cập nhật.',
            default => 'Khách của đặt phòng '.$this->booking_code.' chưa check-in, chưa có thông tin lưu trú để cập nhật.',
        };
    }

    public function depositShortfall(): float
    {
        return max(round((float) $this->deposit_amount - $this->paidAmount(), 2), 0);
    }

    public function checkInProblems(): array
    {
        $code = $this->booking_code;

        $statusProblem = match ($this->status) {
            BookingStatus::Cancelled->value => 'Đặt phòng '.$code.' đã bị hủy, không thể check-in.',
            BookingStatus::Completed->value => 'Đặt phòng '.$code.' đã hoàn tất, không thể check-in.',
            BookingStatus::CheckedIn->value => 'Khách của đặt phòng '.$code.' đã nhận phòng rồi.',
            default => null,
        };

        if ($statusProblem) {
            return [['status', $statusProblem]];
        }

        $problems = [];

        if ($this->check_in_date->isFuture()) {
            $problems[] = ['date', 'Chưa đến ngày nhận phòng ('.$this->check_in_date->format('d/m/Y').').'];
        } elseif ($this->check_out_date->lte(today())) {
            $problems[] = ['date', 'Đã qua ngày trả phòng ('.$this->check_out_date->format('d/m/Y').'), không thể check-in.'];
        }

        if (! $this->assigned_at) {
            $problems[] = ['assignment', 'Đặt phòng chưa được phân phòng. Vui lòng thực hiện Phân phòng trước khi check-in.'];
        }

        $room = $this->room;

        if (! $room) {
            $problems[] = ['room', 'Phòng của đặt phòng không còn tồn tại. Vui lòng phân phòng lại.'];
        } elseif ($overdue = $room->bookings()->overdueStay()->whereKeyNot($this->id)->first()) {
            $problems[] = ['room', 'Phòng '.$room->room_code.' vẫn còn khách của đặt phòng '.$overdue->booking_code
                .' ở quá hạn trả phòng ('.$overdue->check_out_date->format('d/m/Y').'). '
                .'Vui lòng làm thủ tục trả phòng cho khách đó hoặc phân sang phòng khác.'];
        } elseif ($room->status !== RoomStatus::Available->value) {
            $problems[] = ['room', 'Phòng '.$room->room_code.' đang ở trạng thái "'.$room->statusLabel().'", chưa sẵn sàng đón khách. '
                .'Vui lòng cập nhật trạng thái phòng hoặc phân sang phòng khác.'];
        }

        if (($shortfall = $this->depositShortfall()) > 0) {
            $problems[] = ['payment', 'Khách chưa thanh toán đủ tiền cọc: còn thiếu '.number_format($shortfall, 0, ',', '.')
                .' VND. Vui lòng thu tiền trước khi nhận phòng.'];
        }

        return $problems;
    }

    public function paidAmount(): float
    {
        return (float) $this->transactions()->where('status', PaymentTransaction::STATUS_SUCCESS)->sum('amount');
    }

    public function grandTotal(): float
    {
        return round((float) $this->total_price + (float) $this->extra_charges_total, 2);
    }

    public function remainingToPay(): float
    {
        return max(round($this->grandTotal() - $this->paidAmount(), 2), 0);
    }

    public function refreshChargesTotal(): void
    {
        $this->update(['extra_charges_total' => (float) $this->charges()->sum('amount')]);
    }

    public function paymentStatusLabel(): string
    {
        $paid = $this->paidAmount();

        return match (true) {
            $paid <= 0 => 'Chưa thanh toán',
            $paid >= $this->grandTotal() => 'Đã thanh toán đủ',
            $paid < (float) $this->deposit_amount => 'Đã cọc một phần',
            default => 'Đã đặt cọc, còn nợ',
        };
    }

    public function paymentBlockReason(): ?string
    {
        return match (true) {
            $this->hasStatus(BookingStatus::Cancelled) => 'Phiếu đặt phòng đã bị huỷ, không thể ghi nhận thanh toán.',
            $this->remainingToPay() <= 0 => 'Đặt phòng đã được thanh toán đủ, không còn khoản tiền cần thanh toán.',
            default => null,
        };
    }

    public function nights(): int
    {
        return (int) $this->check_in_date->diffInDays($this->original_check_out_date ?? $this->check_out_date);
    }

    public function stayedNights(): int
    {
        return (int) $this->check_in_date->diffInDays($this->check_out_date);
    }

    public function remainingAmount(): float
    {
        return max((float) $this->total_price - (float) $this->deposit_amount, 0);
    }

    public function liveVersion(): string
    {
        $parts = [$this->status, $this->updated_at?->timestamp];

        foreach ($this->payments()->orderBy('id')->get(['id', 'status', 'updated_at']) as $payment) {
            $parts[] = $payment->id.':'.$payment->status.':'.$payment->updated_at?->timestamp;
        }

        $parts[] = $this->cancellation()->value('updated_at');

        return md5(implode('|', $parts));
    }

    public function displayStatusLabel(): string
    {
        return BookingStatus::labelOf($this->status);
    }
}
