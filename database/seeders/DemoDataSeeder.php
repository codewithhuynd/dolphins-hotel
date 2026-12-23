<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\RoomStatus;
use App\Enums\UserRole;
use App\Models\AboutSection;
use App\Models\Booking;
use App\Models\BookingCancellation;
use App\Models\ContactMessage;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Models\Review;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\RoomStatusLog;
use App\Models\RoomType;
use App\Models\Service;
use App\Models\User;
use App\Services\RoomTransferService;
use App\Support\BookingQuote;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
                'confirmed_at' => $checkIn->copy()->subDays(6)->setTime(9, 21),
                'assigned_at' => $checkIn->copy()->subDays(1)->setTime(10, 0),
                'checked_in_at' => $checkIn->copy()->setTime(14, 10),
                'checked_out_at' => $checkOut->copy()->setTime(11, 20),
            ]);

            if (! $booking) {
                continue;
            }

            $this->vnpayDeposit($booking, $booking->booked_at->copy()->addMinutes(6));
            $this->transaction($booking, $booking->remainingToPay(), PaymentTransaction::METHOD_CASH, $checkOut->copy()->setTime(11, 10));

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
        $holdMinutes = (int) config('hotel.online_payment_hold_minutes', 15);

        // Chờ đặt cọc (online): đang giữ chỗ, chưa xếp phòng, còn thời gian thanh toán VNPay.
        if ($booking = $this->createBooking($this->freeType(2, 6, 8), $mainGuest, today()->addDays(6), today()->addDays(8), BookingStatus::AwaitingDeposit, ['booked_at' => now()->subMinutes(3), 'note' => 'Cho mình phòng tầng cao nếu được.'])) {
            $this->unpaidDeposit($booking, now()->addMinutes($holdMinutes - 3), $booking->booking_code.'-1');
        }

        // Chờ đặt cọc (tại quầy): đã xếp phòng, khách hẹn nộp cọc trong 24 giờ.
        if ($booking = $this->createBooking($this->freeRoom(3, 12, 14), null, today()->addDays(12), today()->addDays(14), BookingStatus::AwaitingDeposit, [...$this->walkIn('Ngô Thanh Tâm', '0900000014'), 'booked_at' => now()->subHour()])) {
            $this->unpaidDeposit($booking, now()->addHours(23));
        }

        // Đã xác nhận (online, đã cọc VNPay) nhưng CHƯA xếp phòng: nhận phòng hôm nay và vài ngày tới.
        if ($booking = $this->createBooking($this->freeType(2, 0, 2), $guests[1], today(), today()->addDays(2), BookingStatus::Confirmed, ['booked_at' => now()->subDays(3)])) {
            $this->vnpayDeposit($booking, $booking->booked_at->copy()->addMinutes(5));
        }

        if ($booking = $this->createBooking($this->freeType(4, 3, 5), $mainGuest, today()->addDays(3), today()->addDays(5), BookingStatus::Confirmed, ['booked_at' => now()->subDays(2), 'guest_count' => 4])) {
            $this->vnpayDeposit($booking, $booking->booked_at->copy()->addMinutes(4));
        }

        if ($booking = $this->createBooking($this->freeType(2, 9, 12), $guests[2], today()->addDays(9), today()->addDays(12), BookingStatus::Confirmed, ['booked_at' => now()->subDay()])) {
            $this->vnpayDeposit($booking, $booking->booked_at->copy()->addMinutes(7));
        }

        // Đã xác nhận + đã xếp phòng: sẵn sàng check-in hôm nay (đặt tại quầy, cọc tiền mặt).
        if ($booking = $this->createBooking($this->freeRoom(2, 0, 2, true), null, today(), today()->addDays(2), BookingStatus::Confirmed, $this->walkIn('Đỗ Hoàng Nam', '0900000011'))) {
            $this->counterDeposit($booking, now()->subDay());
        }

        // Đã xác nhận (online) + đã xếp phòng, nhận phòng ngày mai.
        if ($booking = $this->createBooking($this->freeRoom(2, 1, 3), $guests[0], today()->addDay(), today()->addDays(3), BookingStatus::Confirmed, ['booked_at' => now()->subDays(4)])) {
            $this->vnpayDeposit($booking, $booking->booked_at->copy()->addMinutes(3));
        }

        // Đang lưu trú.
        if ($booking = $this->createBooking($this->freeRoom(4, -1, 2, true), $guests[0], today()->subDay(), today()->addDays(2), BookingStatus::CheckedIn, ['guest_count' => 2])) {
            $this->vnpayDeposit($booking, $booking->booked_at->copy()->addMinutes(8));
            $this->checkedIn($booking, [['Trần Minh Anh', '000000000001'], ['Nguyễn Văn Khoa', '000000000003']]);
            $booking->charges()->create(['description' => 'Minibar', 'quantity' => 2, 'unit_price' => 35000, 'amount' => 70000, 'created_by_user_id' => $this->staff?->id]);
            $booking->refreshChargesTotal();

            // Đổi phòng do lỗi khách sạn (UC12): giữ nguyên giá, phòng cũ chuyển sang "Đang dọn".
            $transfers = app(RoomTransferService::class);
            $target = $this->staff ? $transfers->candidates($booking->fresh())->first(fn (array $candidate) => $candidate['problem'] === null && $candidate['same_type']) : null;

            if ($target) {
                $transfers->transfer($booking->fresh(), $target['room'], RoomAssignment::CAUSE_HOTEL_FAULT, 'Vòi sen phòng cũ bị rò nước.', RoomStatus::Cleaning->value, $this->staff);
            }
        }

        if ($booking = $this->createBooking($this->freeRoom(3, -2, 0, true), null, today()->subDays(2), today(), BookingStatus::CheckedIn, [...$this->walkIn('Bùi Đức Thắng', '0900000013'), 'guest_count' => 1])) {
            $this->counterDeposit($booking, now()->subDays(2));
            $this->transaction($booking, $booking->remainingToPay(), PaymentTransaction::METHOD_CASH, now()->subDays(2));
            $this->checkedIn($booking, [['Bùi Đức Thắng', '000000000002']]);
        }

        // Đã hủy: khách sạn hủy (hoàn toàn bộ), khách hủy muộn (mất cọc), hệ thống hủy do quá hạn thanh toán VNPay.
        if ($booking = $this->createBooking($this->freeType(4, 10, 12), $guests[1], today()->addDays(10), today()->addDays(12), BookingStatus::Cancelled)) {
            $this->vnpayDeposit($booking, $booking->booked_at->copy()->addMinutes(5));
            $this->cancelled($booking, BookingCancellation::BY_HOST, 'Phòng cần sửa chữa đột xuất.', (float) $booking->deposit_amount, 0);
        }

        if ($booking = $this->createBooking($this->freeType(2, 1, 2), $guests[2], today()->addDay(), today()->addDays(2), BookingStatus::Cancelled)) {
            $this->vnpayDeposit($booking, $booking->booked_at->copy()->addMinutes(5));
            $this->cancelled($booking, BookingCancellation::BY_GUEST, 'Đổi lịch công tác. [Huỷ muộn: không hoàn cọc theo chính sách]', 0, (float) $booking->deposit_amount);
        }

        if ($booking = $this->createBooking($this->freeType(2, 15, 17), $mainGuest, today()->addDays(15), today()->addDays(17), BookingStatus::Cancelled, ['booked_at' => now()->subHours(2)])) {
            $this->unpaidDeposit($booking, $booking->booked_at->copy()->addMinutes($holdMinutes), $booking->booking_code.'-1', PaymentStatus::Expired);
            $this->cancelled($booking, BookingCancellation::BY_SYSTEM, 'Hệ thống tự hủy: quá hạn thanh toán cọc.', 0, 0);
        }
    }

    private function freeRoom(int $capacity, int $from, int $to, bool $readyNow = false): ?Room
    {
        return Room::bookable()
            ->whereHas('roomType', fn ($query) => $query->where('capacity', '>=', $capacity))
            ->when($readyNow, fn ($query) => $query->where('status', RoomStatus::Available->value))
            ->whereDoesntHave('bookings', fn ($query) => $query->overlapping(today()->addDays($from)->toDateString(), today()->addDays($to)->toDateString()))
            ->orderBy(RoomType::select('capacity')->whereColumn('room_types.id', 'rooms.room_type_id'))->orderBy('id')
            ->first();
    }

    /** Loại phòng còn chỗ (đơn online chưa xếp phòng chỉ giữ chỗ theo loại). */
    private function freeType(int $capacity, int $from, int $to): ?RoomType
    {
        return RoomType::active()->where('capacity', '>=', $capacity)->orderBy('capacity')->orderBy('id')->get()
            ->first(fn (RoomType $type) => $type->availableCount(today()->addDays($from)->toDateString(), today()->addDays($to)->toDateString()) > 0);
    }

    private function createBooking(Room|RoomType|null $target, ?User $guest, Carbon $checkIn, Carbon $checkOut, BookingStatus $status, array $attributes = []): ?Booking
    {
        $room = $target instanceof Room ? $target : null;
        $type = $room?->roomType ?? $target;

        $unavailable = ! $type
            || ($room && $room->bookings()->overlapping($checkIn->toDateString(), $checkOut->toDateString())->exists())
            || (! $room && $type->availableCount($checkIn->toDateString(), $checkOut->toDateString()) <= 0);

        if ($unavailable) {
            $this->command?->warn('Bỏ qua một đơn mẫu ('.$status->label().'): không có phòng trống phù hợp.');

            return null;
        }

        $quote = BookingQuote::make($type, $checkIn->toDateString(), $checkOut->toDateString());
        $bookedAt = $attributes['booked_at'] ?? $checkIn->copy()->min(today())->subDays(4)->setTime(9, 0);
        $confirmed = $status !== BookingStatus::AwaitingDeposit;
        $walkIn = ($attributes['source'] ?? null) === Booking::SOURCE_WALK_IN;
        $assignedAt = $room ? ($attributes['assigned_at'] ?? $bookedAt->copy()->addMinutes(30)) : null;

        $booking = Booking::create(array_merge([
            'booking_code' => self::CODE_PREFIX.sprintf('%02d', ++$this->sequence),
            'user_id' => $guest?->id,
            'room_type_id' => $type->id,
            'room_id' => $room?->id,
            'check_in_date' => $checkIn->toDateString(),
            'check_out_date' => $checkOut->toDateString(),
            'guest_count' => min(2, $type->capacity),
            'contact_name' => $guest?->full_name,
            'contact_phone' => $guest?->phone ?? '0900000000',
            'contact_email' => $guest?->email,
            'room_price' => $quote->roomPrice,
            'total_price' => $quote->totalPrice,
            'deposit_amount' => $quote->depositAmount,
            'status' => $status->value,
            'booked_at' => $bookedAt,
            // Online: tự xác nhận khi VNPay báo thanh toán thành công (không có nhân viên xác nhận).
            'confirmed_at' => $confirmed ? $bookedAt->copy()->addMinutes(5) : ($walkIn ? $bookedAt : null),
            'confirmed_by_user_id' => $walkIn ? $this->staff?->id : null,
        ], $attributes, [
            'assigned_at' => $assignedAt,
            'assigned_by_user_id' => $room ? $this->staff?->id : null,
        ]));

        $booking->forceFill(['created_at' => $booking->booked_at])->saveQuietly();

        if ($room) {
            $booking->roomAssignments()->create([
                'room_id' => $room->id,
                'note' => $walkIn ? 'Xếp phòng khi tiếp nhận đặt phòng tại quầy.' : 'Dữ liệu demo.',
                'assigned_by_user_id' => $this->staff?->id,
                'assigned_at' => $assignedAt,
            ]);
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

    private function unpaidDeposit(Booking $booking, Carbon $deadline, ?string $txnRef = null, PaymentStatus $status = PaymentStatus::Unpaid): void
    {
        Payment::create([
            'booking_id' => $booking->id,
            'transaction_code' => Payment::generateCode(),
            'gateway_txn_ref' => $txnRef,
            'amount' => $booking->deposit_amount,
            'status' => $status->value,
            'deposit_deadline' => $deadline,
        ]);
    }

    /** Cọc đã thanh toán qua VNPay (giao dịch mô phỏng sandbox, không phải tiền thật). */
    private function vnpayDeposit(Booking $booking, Carbon $paidAt): void
    {
        $txnRef = $booking->booking_code.'-1';
        $transactionNo = (string) (14000000 + $booking->id);

        $payment = Payment::withoutEvents(fn () => Payment::create([
            'booking_id' => $booking->id,
            'transaction_code' => Payment::generateCode(),
            'gateway_txn_ref' => $txnRef,
            'amount' => $booking->deposit_amount,
            'status' => PaymentStatus::Paid->value,
            'paid_at' => $paidAt,
            'deposit_deadline' => $booking->booked_at->copy()->addMinutes((int) config('hotel.online_payment_hold_minutes', 15)),
        ]));

        $payment->forceFill(['created_at' => $booking->booked_at])->saveQuietly();

        $booking->transactions()->create([
            'transaction_code' => PaymentTransaction::generateCode(),
            'payment_id' => $payment->id,
            'amount' => $booking->deposit_amount,
            'method' => PaymentTransaction::METHOD_VNPAY,
            'reference_code' => $transactionNo,
            'status' => PaymentTransaction::STATUS_SUCCESS,
            'note' => 'Thanh toán cọc qua VNPay (dữ liệu demo).',
            'gateway_response' => [
                'vnp_TxnRef' => $txnRef, 'vnp_TransactionNo' => $transactionNo, 'vnp_ResponseCode' => '00',
                'vnp_TransactionStatus' => '00', 'vnp_BankCode' => 'NCB', 'vnp_Amount' => (string) ((int) round((float) $booking->deposit_amount * 100)),
            ],
            'recorded_at' => $paidAt,
        ]);
    }

    private function counterDeposit(Booking $booking, Carbon $paidAt): void
    {
        $payment = Payment::withoutEvents(fn () => Payment::create([
            'booking_id' => $booking->id,
            'transaction_code' => Payment::generateCode(),
            'amount' => $booking->deposit_amount,
            'status' => PaymentStatus::Paid->value,
            'paid_at' => $paidAt,
        ]));

        $this->transaction($booking, (float) $booking->deposit_amount, PaymentTransaction::METHOD_CASH, $paidAt, $payment);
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

    /** @param array<int, array{0: string, 1: string}> $guests [họ tên, số giấy tờ], người đầu là người đặt */
    private function checkedIn(Booking $booking, array $guests): void
    {
        $booking->update([
            'checked_in_at' => $booking->check_in_date->copy()->setTime(14, 5),
            'checked_in_by_user_id' => $this->staff?->id,
        ]);

        foreach ($guests as $index => [$name, $documentNumber]) {
            $booking->stayGuests()->create([
                'full_name' => $name,
                'date_of_birth' => '1995-01-01',
                'document_type' => 'cccd',
                'document_number' => $documentNumber,
                'document_last4' => substr($documentNumber, -4),
                'nationality' => 'Việt Nam',
                'phone' => $index === 0 ? $booking->contact_phone : null,
                'is_primary' => $index === 0,
                'recorded_by_user_id' => $this->staff?->id,
            ]);
        }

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
}
