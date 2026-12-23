<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\RoomStatus;
use App\Enums\UserRole;
use App\Http\Controllers\ProofFileController;
use App\Models\AboutSection;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\ContactMessage;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Models\Review;
use App\Models\Room;
use App\Models\RoomStatusLog;
use App\Models\Service;
use App\Models\User;
use App\Support\BookingQuote;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    public const CODE_PREFIX = 'BK-DEMO';

    private ?User $staff = null;

    private int $sequence = 0;

    public function run(): void
    {
        if (! Room::exists()) {
            $this->command?->warn('Chưa có phòng nào. Hãy chạy RoomSeeder (hoặc tự thêm phòng) trước.');

            return;
        }

        DB::transaction(function () {
            $this->staff = User::where('role', UserRole::Receptionist->value)->whereNotNull('email_verified_at')->oldest('id')->first()
                ?? User::where('role', UserRole::Host->value)->oldest('id')->first();

            $this->seedContent();
            $this->removeOldDemoBookings();

            $guests = $this->demoGuests();
            $this->seedHistory($guests);
            $this->seedCurrent($guests);
        });

        $this->command?->info('Đã nạp '.Booking::where('booking_code', 'like', self::CODE_PREFIX.'%')->count().' đơn đặt phòng mẫu.');
    }

    private function seedContent(): void
    {
        PaymentMethod::firstOrCreate(['name' => 'Chuyển khoản (tài khoản mẫu)'], [
            'type' => 'bank_transfer',
            'bank_name' => 'Ngân hàng mẫu',
            'account_name' => 'DOLPHINS HOTEL DEMO',
            'account_number' => '0000000000',
            'description' => 'Tài khoản MẪU để demo, không chuyển tiền thật.',
            'is_active' => true,
        ]);

        PaymentMethod::firstOrCreate(['name' => 'Tiền mặt tại quầy'], [
            'type' => 'cash',
            'description' => 'Thanh toán trực tiếp tại quầy lễ tân trước hạn đặt cọc.',
            'is_active' => true,
        ]);

        foreach ([
            'Lễ tân 24/7' => 'Đội ngũ lễ tân trực suốt ngày đêm, hỗ trợ nhận phòng, gửi hành lý và giải đáp mọi yêu cầu của khách.',
            'Bữa sáng tự chọn' => 'Thực đơn Á - Âu phục vụ từ 6:30 đến 9:30 mỗi ngày tại nhà hàng tầng trệt.',
            'Giặt ủi trong ngày' => 'Nhận đồ trước 9:00 sáng và giao lại trong ngày. Tính phí theo số lượng.',
            'Đưa đón sân bay' => 'Xe riêng đưa đón theo lịch bay, vui lòng đặt trước ít nhất 12 tiếng.',
            'Dọn phòng hằng ngày' => 'Thay khăn, bổ sung nước uống và vệ sinh phòng mỗi ngày theo giờ khách chọn.',
            'Hỗ trợ đặt tour' => 'Tư vấn lịch trình tham quan trong thành phố và đặt vé giúp khách.',
        ] as $title => $description) {
            Service::firstOrCreate(['title' => $title], ['description' => $description]);
        }

        foreach ([
            'Về Dolphins Hotel' => 'Dolphins Hotel mang đến không gian nghỉ ngơi sáng, thoáng và yên tĩnh cho cả chuyến công tác lẫn kỳ nghỉ cùng gia đình.',
            'Phòng nghỉ cho mọi nhu cầu' => 'Từ phòng đôi gọn gàng đến suite cho nhóm đông, mỗi phòng đều được dọn và kiểm tra kỹ trước khi đón khách.',
            'Đặt phòng rõ ràng' => 'Giá, tiền cọc và chính sách huỷ đều hiển thị trước khi bạn xác nhận. Theo dõi đơn đặt phòng mọi lúc trên website.',
        ] as $title => $description) {
            AboutSection::firstOrCreate(['title' => $title], ['description' => $description]);
        }

        foreach ([
            ['Trần Minh Anh', 'minhanh@example.com', 'Khách sạn có hỗ trợ nhận phòng sớm lúc 10 giờ sáng không ạ?', 'unread'],
            ['Lê Quốc Bảo', 'quocbao@example.com', 'Mình cần xuất hoá đơn công ty cho đoàn 6 người thì liên hệ ai?', 'unread'],
            ['Phạm Thu Hà', 'thuha@example.com', 'Phòng gia đình có thể kê thêm giường phụ cho bé không?', 'read'],
        ] as [$name, $email, $message, $status]) {
            ContactMessage::firstOrCreate(['email' => $email, 'message' => $message], ['name' => $name, 'status' => $status]);
        }
    }

    private function removeOldDemoBookings(): void
    {
        $bookings = Booking::withTrashed()->where('booking_code', 'like', self::CODE_PREFIX.'%')->get();

        Room::whereIn('status', [RoomStatus::Occupied->value, RoomStatus::Cleaning->value])->get()
            ->filter(fn (Room $room) => $bookings->contains('id', $room->statusLogs()->first()?->booking_id))
            ->each(fn (Room $room) => $room->changeStatus(RoomStatus::Available, ['note' => 'Làm mới dữ liệu demo.']));

        Payment::whereIn('booking_id', $bookings->pluck('id'))->whereNotNull('proof_image')->pluck('proof_image')
            ->each(fn (string $path) => ProofFileController::delete($path));

        $bookings->each->forceDelete();
    }

    private function demoGuests(): array
    {
        return collect([
            ['Trần Minh Anh', 'demo.minhanh@example.com', '0900000001'],
            ['Lê Quốc Bảo', 'demo.quocbao@example.com', '0900000002'],
            ['Phạm Thu Hà', 'demo.thuha@example.com', '0900000003'],
        ])->map(function (array $row) {
            [$name, $email, $phone] = $row;
            $user = User::firstOrNew(['email' => $email]);

            if (! $user->exists) {
                $user->fill(['full_name' => $name, 'phone' => $phone, 'password' => Str::random(40), 'role' => UserRole::Guest->value]);
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            return $user;
        })->all();
    }

    private function seedHistory(array $guests): void
    {
        $reviews = [
            [5, 'Phòng sạch, yên tĩnh, lễ tân nhiệt tình. Sẽ quay lại!'],
            [4, 'Vị trí thuận tiện, phòng đúng như mô tả. Bữa sáng nên đa dạng hơn.'],
            [5, 'Gia đình mình rất hài lòng, nhận phòng nhanh chóng.'],
            [4, 'Giá hợp lý, giường êm. Thang máy hơi chậm giờ cao điểm.'],
            [5, null],
            [3, 'Phòng ổn nhưng cách âm chưa tốt lắm.'],
            [5, 'Đặt phòng trên web dễ, thông tin cọc rõ ràng.'],
            [4, 'Nhân viên hỗ trợ đưa đón sân bay đúng giờ.'],
        ];

        $rooms = Room::orderBy('id')->get();

        foreach ([[152, 2], [138, 3], [121, 2], [109, 1], [95, 3], [82, 2], [70, 2], [58, 4], [47, 2], [36, 3], [27, 2], [19, 2], [12, 3], [8, 2]] as $index => [$daysAgo, $nights]) {
            $room = $rooms[$index % $rooms->count()];
            $guest = $guests[$index % count($guests)];
            $checkIn = today()->subDays($daysAgo);
            $checkOut = $checkIn->copy()->addDays($nights);

            $booking = $this->createBooking($room, $guest, $checkIn, $checkOut, BookingStatus::Completed, [
                'booked_at' => $checkIn->copy()->subDays(6)->setTime(9, 15),
                'confirmed_at' => $checkIn->copy()->subDays(6)->setTime(10, 0),
                'checked_in_at' => $checkIn->copy()->setTime(14, 10),
                'checked_out_at' => $checkOut->copy()->setTime(11, 20),
            ]);

            if (! $booking) {
                continue;
            }

            $this->paidPayment($booking, PaymentType::Deposit, (float) $booking->deposit_amount, 'banking', $checkIn->copy()->subDays(5)->setTime(15, 0));
            $this->paidPayment($booking, PaymentType::Final, $booking->remainingToPay(), 'cash', $checkOut->copy()->setTime(11, 10));

            if ($review = $reviews[$index] ?? null) {
                $created = Review::create([
                    'booking_id' => $booking->id, 'user_id' => $guest->id, 'room_id' => $room->id, 'room_type_id' => $room->room_type_id,
                    'rating' => $review[0], 'comment' => $review[1],
                ]);
                $created->forceFill(['created_at' => $checkOut->copy()->addDay()->setTime(20, 0)])->saveQuietly();
            }
        }
    }

    private function seedCurrent(array $guests): void
    {
        $mainGuest = User::where('role', UserRole::Guest->value)->whereNotNull('email_verified_at')
            ->whereNull('locked_at')->where('email', 'not like', '%@example.com')->oldest('id')->first() ?? $guests[0];

        $this->createBooking($this->freeRoom(4, 5, 7), $mainGuest, today()->addDays(5), today()->addDays(7), BookingStatus::Pending, ['note' => 'Cho mình phòng tầng cao nếu được.']);
        $this->createBooking($this->freeRoom(6, 9, 12), $guests[1], today()->addDays(9), today()->addDays(12), BookingStatus::Pending);

        if ($booking = $this->createBooking($this->freeRoom(3, 6, 8), $mainGuest, today()->addDays(6), today()->addDays(8), BookingStatus::AwaitingDeposit)) {
            $this->deposit($booking, PaymentStatus::Unpaid);
        }

        if ($booking = $this->createBooking($this->freeRoom(2, 7, 9), $guests[2], today()->addDays(7), today()->addDays(9), BookingStatus::AwaitingDeposit)) {
            $this->deposit($booking, PaymentStatus::Pending, $this->proofImage());
        }

        if ($booking = $this->createBooking($this->freeRoom(2, 0, 2, true), null, today(), today()->addDays(2), BookingStatus::Confirmed, $this->walkIn('Đỗ Hoàng Nam', '0900000011'))) {
            $this->paidPayment($booking, PaymentType::Deposit, (float) $booking->deposit_amount, 'cash', now()->subDay());
        }

        if ($booking = $this->createBooking($this->freeRoom(4, 1, 3), null, today()->addDay(), today()->addDays(3), BookingStatus::Confirmed, [...$this->walkIn('Vũ Thị Lan', '0900000012'), 'assigned_at' => null])) {
            $this->paidPayment($booking, PaymentType::Deposit, (float) $booking->deposit_amount, 'cash', now()->subDay());
        }

        if ($booking = $this->createBooking($this->freeRoom(4, -1, 2, true), $guests[0], today()->subDay(), today()->addDays(2), BookingStatus::CheckedIn)) {
            $this->paidPayment($booking, PaymentType::Deposit, (float) $booking->deposit_amount, 'banking', now()->subDays(3));
            $this->checkedIn($booking, 'Trần Minh Anh', '000000000001');
            $booking->charges()->create(['description' => 'Minibar', 'quantity' => 2, 'unit_price' => 35000, 'amount' => 70000, 'created_by_user_id' => $this->staff?->id]);
            $booking->refreshChargesTotal();
        }

        if ($booking = $this->createBooking($this->freeRoom(3, -2, 0, true), null, today()->subDays(2), today(), BookingStatus::CheckedIn, $this->walkIn('Bùi Đức Thắng', '0900000013'))) {
            $this->paidPayment($booking, PaymentType::Deposit, (float) $booking->deposit_amount, 'cash', now()->subDays(2));
            $this->transaction($booking, $booking->remainingToPay(), 'cash', now()->subDays(2));
            $this->checkedIn($booking, 'Bùi Đức Thắng', '000000000002');
        }

        if ($booking = $this->createBooking($this->freeRoom(4, 10, 12), $guests[1], today()->addDays(10), today()->addDays(12), BookingStatus::Cancelled)) {
            $this->paidPayment($booking, PaymentType::Deposit, (float) $booking->deposit_amount, 'banking', now()->subDay());
            $this->cancelled($booking, BookingCancellation::BY_HOST, 'Phòng cần sửa chữa đột xuất.', (float) $booking->deposit_amount, 0);
        }

        if ($booking = $this->createBooking($this->freeRoom(2, 1, 2), $guests[2], today()->addDay(), today()->addDays(2), BookingStatus::Cancelled)) {
            $this->paidPayment($booking, PaymentType::Deposit, (float) $booking->deposit_amount, 'banking', now()->subDays(3));
            $this->cancelled($booking, BookingCancellation::BY_GUEST, 'Đổi lịch công tác. [Huỷ muộn: không hoàn cọc theo chính sách]', 0, (float) $booking->deposit_amount);
        }
    }

    private function freeRoom(int $capacity, int $from, int $to, bool $readyNow = false): ?Room
    {
        return Room::bookable()
            ->whereHas('roomType', fn ($query) => $query->where('capacity', '>=', $capacity))
            ->when($readyNow, fn ($query) => $query->where('status', RoomStatus::Available->value))
            ->whereDoesntHave('bookings', fn ($query) => $query->overlapping(today()->addDays($from)->toDateString(), today()->addDays($to)->toDateString()))
            ->orderBy(\App\Models\RoomType::select('capacity')->whereColumn('room_types.id', 'rooms.room_type_id'))->orderBy('id')
            ->first();
    }

    private function createBooking(?Room $room, ?User $guest, Carbon $checkIn, Carbon $checkOut, BookingStatus $status, array $attributes = []): ?Booking
    {
        if (! $room || $room->bookings()->overlapping($checkIn->toDateString(), $checkOut->toDateString())->exists()) {
            $this->command?->warn('Bỏ qua một đơn mẫu ('.$status->label().'): không có phòng trống phù hợp.');

            return null;
        }

        $quote = BookingQuote::make($room, $checkIn->toDateString(), $checkOut->toDateString());
        $bookedAt = $attributes['booked_at'] ?? ($status === BookingStatus::Pending ? now() : $checkIn->copy()->min(today())->subDays(4)->setTime(9, 0));
        $confirmed = $status !== BookingStatus::Pending;
        $confirmedAt = $attributes['confirmed_at'] ?? ($confirmed ? $bookedAt->copy()->addHour() : null);

        $booking = Booking::create(array_merge([
            'booking_code' => self::CODE_PREFIX.sprintf('%02d', ++$this->sequence),
            'user_id' => $guest?->id,
            'room_type_id' => $room->room_type_id,
            'room_id' => $room->id,
            'check_in_date' => $checkIn->toDateString(),
            'check_out_date' => $checkOut->toDateString(),
            'guest_count' => min(2, $room->capacity),
            'contact_name' => $guest?->full_name,
            'contact_phone' => $guest?->phone ?? '0900000000',
            'contact_email' => $guest?->email,
            'room_price' => $quote->roomPrice,
            'total_price' => $quote->totalPrice,
            'deposit_amount' => $quote->depositAmount,
            'status' => $status->value,
            'booked_at' => $bookedAt,
            'confirmed_at' => $confirmedAt,
            'confirmed_by_user_id' => $confirmed ? $this->staff?->id : null,
            'assigned_at' => $confirmedAt,
            'assigned_by_user_id' => $confirmed ? $this->staff?->id : null,
        ], $attributes));

        $booking->forceFill(['created_at' => $booking->booked_at])->saveQuietly();

        if ($booking->assigned_at) {
            $booking->roomAssignments()->create([
                'room_id' => $room->id, 'note' => 'Dữ liệu demo.',
                'assigned_by_user_id' => $this->staff?->id, 'assigned_at' => $booking->assigned_at,
            ]);
        } elseif ($confirmed) {
            $booking->update(['assigned_by_user_id' => null]);
        }

        return $booking;
    }

    private function walkIn(string $name, string $phone): array
    {
        return [
            'source' => Booking::SOURCE_WALK_IN,
            'created_by_user_id' => $this->staff?->id,
            'contact_name' => $name,
            'contact_phone' => $phone,
            'contact_email' => null,
        ];
    }

    private function deposit(Booking $booking, PaymentStatus $status, ?string $proof = null): void
    {
        Payment::create([
            'booking_id' => $booking->id,
            'type' => PaymentType::Deposit->value,
            'transaction_code' => 'DEP-'.strtoupper(Str::random(10)),
            'deposit_amount' => $booking->deposit_amount,
            'payment_method' => 'banking',
            'status' => $status->value,
            'proof_image' => $proof,
            'deposit_deadline' => now()->addHours((int) config('hotel.deposit_deadline_hours', 24)),
        ]);
    }

    private function paidPayment(Booking $booking, PaymentType $type, float $amount, string $method, Carbon $paidAt): void
    {
        $payment = Payment::withoutEvents(fn () => Payment::create([
            'booking_id' => $booking->id,
            'type' => $type->value,
            'transaction_code' => ($type === PaymentType::Deposit ? 'DEP-' : 'FIN-').strtoupper(Str::random(10)),
            'deposit_amount' => $amount,
            'payment_method' => $method,
            'status' => PaymentStatus::Paid->value,
            'paid_at' => $paidAt,
        ]));

        $payment->forceFill(['created_at' => $paidAt])->saveQuietly();

        $this->transaction($booking, $amount, $method, $paidAt, $payment);
    }

    private function transaction(Booking $booking, float $amount, string $method, Carbon $paidAt, ?Payment $payment = null): void
    {
        $booking->transactions()->create([
            'transaction_code' => PaymentTransaction::generateCode(),
            'payment_id' => $payment?->id,
            'amount' => $amount,
            'method' => $method,
            'status' => PaymentTransaction::STATUS_SUCCESS,
            'note' => 'Dữ liệu demo.',
            'recorded_by_user_id' => $this->staff?->id,
            'recorded_at' => $paidAt,
        ]);
    }

    private function checkedIn(Booking $booking, string $name, string $documentNumber): void
    {
        $booking->update([
            'checked_in_at' => $booking->check_in_date->copy()->setTime(14, 5),
            'checked_in_by_user_id' => $this->staff?->id,
        ]);

        $booking->stayGuests()->create([
            'full_name' => $name,
            'date_of_birth' => '1995-01-01',
            'document_type' => 'cccd',
            'document_number' => $documentNumber,
            'document_last4' => substr($documentNumber, -4),
            'nationality' => 'Việt Nam',
            'phone' => $booking->contact_phone,
            'is_primary' => true,
            'recorded_by_user_id' => $this->staff?->id,
        ]);

        $booking->room->changeStatus(RoomStatus::Occupied, ['source' => RoomStatusLog::SOURCE_CHECK_IN, 'booking_id' => $booking->id]);
    }

    private function cancelled(Booking $booking, string $by, string $reason, float $refund, float $forfeited): void
    {
        BookingCancellation::create([
            'booking_id' => $booking->id,
            'cancelled_by_user_id' => $by === BookingCancellation::BY_GUEST ? $booking->user_id : $this->staff?->id,
            'cancelled_by_type' => $by,
            'reason' => $reason,
            'refund_amount' => $refund,
            'forfeited_amount' => $forfeited,
            'bank_name' => $refund > 0 ? 'Ngân hàng mẫu' : null,
            'bank_account_number' => $refund > 0 ? '0000000001' : null,
            'bank_account_name' => $refund > 0 ? mb_strtoupper(Str::ascii($booking->contact_name)) : null,
            'refund_info_submitted_at' => $refund > 0 ? now() : null,
            'refund_completed' => $refund <= 0,
            'cancelled_at' => now(),
        ]);
    }

    private function proofImage(): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $image = imagecreatetruecolor(480, 300);
        imagefill($image, 0, 0, imagecolorallocate($image, 249, 247, 242));
        $navy = imagecolorallocate($image, 28, 53, 87);

        foreach (['ANH MINH CHUNG MAU - CHI DE DEMO', 'Dolphins Hotel', 'Khong phai giao dich that'] as $line => $text) {
            imagestring($image, 5, 60, 90 + $line * 40, $text, $navy);
        }

        ob_start();
        imagepng($image);
        $path = 'payment_proofs/demo-proof-'.Str::random(8).'.png';
        Storage::disk(ProofFileController::DISK)->put($path, (string) ob_get_clean());

        return $path;
    }
}
