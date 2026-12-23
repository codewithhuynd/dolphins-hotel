# Dolphins Hotel Booking System

Đồ án môn **Công nghệ phần mềm**: hệ thống quản lý đặt phòng khách sạn trực tuyến, xây dựng bằng Laravel 12 (PHP 8.2+). Ba vai trò: **khách (guest)**, **lễ tân (receptionist)** và **chủ khách sạn (host)**.

## Luồng nghiệp vụ chính

1. **Khách tìm phòng theo loại phòng** (Standard, Family, Deluxe, Suite...). Kết quả hiện ảnh, giá, sức chứa, "Còn N phòng" và tổng tiền dự kiến; không hiện mã phòng.
2. **Khách đặt phòng = thanh toán cọc qua VNPay.** Bấm "Đặt phòng và thanh toán": hệ thống giữ chỗ (đơn *Chờ đặt cọc*, chưa xếp phòng) trong 15 phút và chuyển sang cổng VNPay.
   - Thanh toán thành công → đơn **tự động "Đã xác nhận"**, khách nhận email, lễ tân nhận thông báo "đơn mới cần xếp phòng".
   - Thanh toán thất bại → đơn vẫn chờ cọc, khách bấm "Thanh toán lại" khi còn hạn.
   - Quá hạn chưa thanh toán → hệ thống tự hủy đơn và trả chỗ cho người khác. Nếu tiền về sau khi đơn đã hủy, giao dịch vẫn được ghi nhận và đơn được đánh dấu cần hoàn toàn bộ.
3. **Lễ tân xếp phòng** cụ thể cho đơn đã xác nhận (QĐ10): chỉ phòng cùng loại khách đặt, không bảo trì, không trùng lịch với đơn đã xếp; phòng *Đang dọn* vẫn xếp được, phòng *Có khách* chỉ xếp khi khách hiện tại trả phòng trước ngày nhận. Màn hình xếp phòng hiện tầng, ghi chú, khách trước / khách sau và kết luận từng phòng; khi loại phòng còn chỗ nhưng không phòng nào trống liền mạch, hệ thống gợi ý **dồn phòng** (bấm "Áp dụng"). Xếp lại phòng trước ngày nhận bắt buộc nhập lý do. Ô **Việc cần làm** trên danh sách đặt phòng gom: đơn chưa xếp phòng, khách đến / đi hôm nay, khách ở quá hạn.
4. **Check-in**: đơn phải đã xếp phòng, phòng sẵn sàng, đã đủ cọc; khai báo lưu trú **đủ số khách** của đơn (dòng đầu là người đặt).
5. **Đổi phòng** (khách đang lưu trú): chọn nguyên nhân *Lỗi khách sạn* (giữ nguyên giá) hoặc *Khách yêu cầu* (đổi sang loại khác thì cộng/trừ chênh lệch = số đêm còn lại × (giá loại mới − giá đã chốt)), nhập lý do, chọn trạng thái phòng cũ (Bảo trì / Đang dọn); có phiếu đổi phòng để in.
6. **Check-out**: thu đủ tiền, in **phiếu thanh toán** (không phải hóa đơn GTGT). Trả phòng sớm: ngày trả được cắt về hôm nay, lưu ngày trả ban đầu, **không giảm tiền phòng** (QĐ14). Đơn chuyển *Hoàn tất*.
7. **Đặt tại quầy:** lễ tân chọn loại phòng và phòng trống cụ thể (đơn được xếp phòng ngay); khách nộp cọc tại quầy ngay hoặc trong hạn 24/48/72/168 giờ.

Trùng lịch theo chuẩn nửa mở `[nhận phòng, trả phòng)`: đơn 10→15 và 15→18 không trùng; 10→15 và 13→18 trùng (xem `tests/Feature/Booking/OverlapExamplesTest.php`).

Tên khách sạn, giờ nhận phòng (mặc định 14:00) và giờ trả phòng (12:00) chỉnh trong **Cài đặt khách sạn**; hiển thị trên trang loại phòng, email và phiếu thanh toán.

Trạng thái đơn: *Chờ đặt cọc* → *Đã xác nhận* → *Đang lưu trú* → *Hoàn tất*, hoặc *Đã hủy*.

## Yêu cầu

- PHP 8.2 trở lên, Composer 2
- MySQL 5.7+ hoặc MariaDB 10.3+
- Node.js 18+ và npm (biên dịch giao diện)

## Cài đặt

```bash
composer install
cp .env.example .env
php artisan key:generate
npm install
npm run build
```

Tạo database `hotel_booking`, cấu hình `DB_*` trong `.env` (`SESSION_DRIVER=file` mặc định, không cần bảng sessions), rồi:

```bash
php artisan migrate:fresh --seed
php artisan storage:link
php artisan serve
```

Mở `http://localhost:8000`.

### Tài khoản mẫu (mật khẩu `12345678`)

| Vai trò | Email |
|---|---|
| Chủ khách sạn | `host@gmail.com` |
| Lễ tân | `letan@gmail.com` |
| Khách | `guest1@gmail.com`, `guest2@gmail.com` |

Dữ liệu mẫu gồm 4 loại phòng, 20 phòng (tầng 1–4) và các đơn ở đủ trạng thái: đang giữ chỗ chờ VNPay, đã xác nhận chưa xếp phòng, đã xếp phòng, đang lưu trú, đã hoàn tất, đã hủy (do khách, khách sạn, hệ thống). Chạy lại `php artisan db:seed --class=DemoDataSeeder` để làm mới riêng các đơn mã `BK-DEMO...` (ngày tính theo hôm chạy lệnh).

## Cấu hình VNPay (sandbox)

1. Đăng ký tài khoản thử nghiệm tại <https://sandbox.vnpayment.vn/devreg/>. VNPay gửi email chứa **TMN code** (`vnp_TmnCode`) và **hash secret** (`vnp_HashSecret`).
2. Điền vào `.env` (không commit khóa thật lên git):

   ```dotenv
   VNPAY_TMN_CODE=mã_tmn_của_bạn
   VNPAY_HASH_SECRET=chuỗi_bí_mật_của_bạn
   VNPAY_URL=https://sandbox.vnpayment.vn/paymentv2/vpcpay.html
   VNPAY_RETURN_URL=          # để trống = http://<app>/payments/vnpay/return
   ```

3. Thẻ test sandbox (ngân hàng NCB): số thẻ `9704198526191432198`, tên `NGUYEN VAN A`, ngày phát hành `07/15`, OTP `123456`.
4. **Return URL** (`/payments/vnpay/return`) là nơi trình duyệt khách quay về; ứng dụng ghi nhận kết quả tại đây nên chạy trên máy cá nhân vẫn hoạt động.
   **IPN URL** (`/payments/vnpay/ipn`) do máy chủ VNPay gọi trực tiếp, chỉ dùng được khi ứng dụng có địa chỉ công khai (khai báo IPN URL trong trang quản trị merchant sandbox). Hai đường cùng xử lý idempotent: gọi lặp không tạo giao dịch trùng.

Các tham số khác: `HOTEL_ONLINE_PAYMENT_HOLD_MINUTES` (thời gian giữ chỗ chờ thanh toán, mặc định 15 phút), `HOTEL_MAX_UNPAID_BOOKINGS_PER_GUEST` (số đơn chờ cọc tối đa mỗi khách, mặc định 3).

## Lịch tự động

Lệnh `payments:expire-deposits` (tự hủy đơn quá hạn thanh toán cọc) chạy mỗi phút; `bookings:expire` (no-show) chạy mỗi giờ. Khi phát triển cục bộ, mở thêm một terminal:

```bash
php artisan schedule:work
```

Trên máy chủ, cấu hình cron gọi `php artisan schedule:run` mỗi phút.

## Kiểm thử

```bash
php artisan test
```

Test chạy trên SQLite in-memory với TMN code/hash secret giả khai báo trong `phpunit.xml`.
