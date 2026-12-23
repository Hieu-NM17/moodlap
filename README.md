# MoodLAP — Hệ thống hỗ trợ ôn tập trắc nghiệm siêu nhẹ (kế thừa Moodle ILAP)

**MoodLAP** là ứng dụng web độc lập, siêu nhẹ (~0.4 MB mã nguồn), kế thừa trọn bộ **7 phân hệ hỗ trợ người học ôn tập trắc nghiệm** từ bản fork [Hieu-NM17/moodle](https://github.com/Hieu-NM17/moodle) (báo cáo Nhóm 06 – Hệ thống ILAP). Hệ thống sử dụng giao diện **Moodle Boost + Theme ILAP** (Bootstrap 5, FontAwesome 6, Chart.js qua CDN) và chạy trực tiếp trên **Laragon** (PHP 8.x + MySQL 8.x) mà không cần Docker hay cài đặt Moodle Core phức tạp.

## Tính năng cốt lõi

1. **Giao diện Moodle Boost + Theme ILAP**: Thanh điều hướng trên cùng, bảng màu `#2563EB` / `#F8FAFC`, thẻ câu hỏi `.que`, hỗ trợ chuyển đổi song ngữ **Tiếng Việt / Tiếng Anh** ngay trên navbar.
2. **Chế độ ôn tập (`local_studymode`) & Không gian tự học cá nhân (My Study Space)**:
   - Công tắc bật/tắt Study Mode tức thì trên navbar (`body.local-studymode-active`), tự chuyển hướng an toàn về Dashboard khi tắt từ các trang ôn tập/không gian tự học.
   - **Ngân hàng câu hỏi chuẩn Moodle Boost (`mod_qbank`)**: 4 tab *Câu hỏi | Danh mục | Nhập | Xuất*, lọc theo danh mục/loại/từ khóa, **Xem trước tương tác (Preview)**, chỉnh sửa, **Nhân bản**, **Di chuyển/Xóa hàng loạt**.
   - Hỗ trợ 3 dạng câu hỏi: **Trắc nghiệm 1 đáp án (`single`)**, **Nhiều đáp án có chấm điểm từng phần (`multiple`)**, và **Đúng/Sai (`truefalse`)**.
   - Hỗ trợ **Nhập/Xuất 4 định dạng**: **Moodle XML (`.xml`)**, **Moodle GIFT (`.gift`/`.txt`)**, **JSON (`.json`)**, **CSV (`.csv`)**. Có sẵn **4 file mẫu tải về**, nút **1-click Copy Prompt cho AI** (ChatGPT/Gemini/Claude) và tab **Dán trực tiếp JSON** không cần lưu file.
   - **Tạo & chỉnh sửa Quiz 2 bước chuẩn Moodle (`mod_quiz`)**: Biểu mẫu cài đặt accordion (*Chung, Thời gian, Điểm số, Bố cục & Hành vi, Tùy chọn xem lại*) + trang chỉnh sửa câu hỏi (thêm từ ngân hàng có nút **Chọn tất cả**, thêm ngẫu nhiên, tạo câu mới, sửa điểm từng câu, đổi thứ tự `↑`/`↓`, bật xáo trộn câu hỏi).
3. **Làm lại câu hỏi sai (`local_quizretry`)**:
   - Thẻ luyện tập lại câu sai/bỏ trống trên trang **Xem lại bài làm** và **Tổng quan Quiz** khi bật Chế độ ôn tập.
   - Tách biệt hoàn toàn khỏi lượt làm bài và điểm số gốc.
   - Nút **Kiểm tra (Check)** phản hồi tức thì từng câu, lặp nhiều vòng (`parent_id`), tiếp tục phiên đang làm dở, xem **Lịch sử luyện tập**, và tự khóa nếu đề ẩn đáp án đúng.
4. **Đồng hồ học tập Pomodoro & Quiz Pacing (`local_studytimer`)**:
   - Popup nổi kéo-thả & đổi kích thước (`290–460px`), thu gọn về badge `MM:SS` trên navbar, preset `25p-5p` / `50p-10p` / `Tùy chỉnh`, tự lặp chu kỳ, chuông báo Web Audio 3 nốt, đồng bộ đa tab qua `localStorage`.
   - Màn hình khóa giờ nghỉ toàn trang (Break Lock Overlay) bền vững qua F5 kèm nút *Kết thúc nghỉ sớm*.
   - **Quiz Pacing** trên trang làm bài: tự reset khi đổi câu, cảnh báo vàng (80%), đỏ + thông báo nhắc (100%) theo mục tiêu giây/câu.
5. **Biểu đồ tròn thống kê kết quả Quiz (Doughnut Chart) & Bộ lọc xem lại**: Đặt cạnh bảng tóm tắt trên trang xem lại bài làm (`Đúng`, `Sai`, `Đúng một phần`), điểm tổng, nút *Xem bảng dữ liệu biểu đồ*, và thanh lọc nhanh câu hỏi theo trạng thái **Tất cả / Đúng / Sai / Chưa trả lời / Đúng một phần** (đồng bộ tham số `?filter=` trên URL).
6. **Biểu đồ đường theo dõi điểm số qua các lần làm bài (Line Chart)**: Đường cong mượt nối điểm các lần làm đã hoàn thành trên trang tổng quan Quiz kèm *Xem bảng dữ liệu biểu đồ*.
7. **Thống kê tổng thời gian học tập (`local_calculatestudytime`)**:
   - Heartbeat 30 giây khi làm bài Quiz, tự tạm dừng khi ẩn tab, đang trong giờ nghỉ Break, hoặc không tương tác > 60 giây.
   - Hiển thị ngay dưới khối **Dòng thời gian (Timeline)** trên Dashboard, gồm tổng tích lũy (`HH : MM` & `Xh Ym`) và biểu đồ cột SVG có tooltip theo 3 bộ lọc **Ngày** (6 khung 4h) / **Tuần** (T2–CN) / **Tháng** (Tuần 1–5).
8. **Tự động lưu đáp án (Auto-save) & Tự động kiểm tra cập nhật từ GitHub**:
   - Tự động lưu ngầm lựa chọn và trạng thái đánh dấu câu hỏi khi làm bài Quiz (`attempt_autosave.php`) và phiên luyện tập lại câu sai (`retry_autosave.php`).
   - Định kỳ **mỗi 5 phút** kiểm tra commit mới trên GitHub (`api/updater.php` + `updater.js`), hiển thị thông báo nổi ở góc dưới trái kèm nút **Cập nhật ngay** (tự động ẩn khi đang làm bài quiz và chỉ `git pull --ff-only` khi thư mục cục bộ không có thay đổi chưa commit).

## Yêu cầu hệ thống

- **Windows 10/11** với **Laragon** (khuyên dùng PHP **8.1+** và MySQL **8.0+** / MariaDB **10.6+**).
- Extensions PHP mặc định của Laragon: `pdo_mysql`, `mbstring`, `dom`, `simplexml`, `json`.
- Trình duyệt hiện đại (Edge / Chrome / Firefox) có kết nối Internet để tải CDN (Bootstrap 5, FontAwesome 6, Chart.js).

## Hướng dẫn cài đặt và chạy chi tiết trên Laragon

### Cách 1: Cài đặt nhanh bằng thư mục `www` của Laragon

1. **Clone mã nguồn vào thư mục `www` của Laragon** (thay `C:\laragon` bằng đường dẫn cài đặt Laragon của bạn, ví dụ `D:\SOFTWARE\laragon`):
   ```powershell
   cd D:\SOFTWARE\laragon\www
   git clone https://github.com/Hieu-NM17/moodlap.git
   ```
   > Sau bước này, bạn truy cập qua `http://localhost/moodlap/public`. Nếu muốn đường dẫn đẹp `http://moodlap.test` hoặc `http://localhost/moodlap`, hãy làm theo **Cách 2 (Junction / Symlink)** bên dưới.

### Cách 2: Để mã nguồn riêng và tạo Junction (khuyên dùng)

1. **Clone mã nguồn vào thư mục làm việc của bạn** (ví dụ `E:\Coding\moodlap`):
   ```powershell
   cd E:\Coding
   git clone https://github.com/Hieu-NM17/moodlap.git
   ```
2. **Tạo Junction (symlink thư mục) từ `laragon\www\moodlap` trỏ tới `E:\Coding\moodlap\public`** (mở PowerShell, không cần quyền Admin):
   ```powershell
   New-Item -ItemType Junction -Path "D:\SOFTWARE\laragon\www\moodlap" -Target "E:\Coding\moodlap\public"
   ```
   *(Thay `D:\SOFTWARE\laragon\www` và `E:\Coding\moodlap` cho khớp máy của bạn.)*

### Bước 3: Khởi động Laragon và cơ sở dữ liệu

1. Mở **Laragon** → bấm **Start All** để khởi chạy **Apache** và **MySQL**.
2. Nếu Laragon bật *Auto virtual hosts*, hãy bấm **Stop** rồi **Start All** (hoặc **Reload**) một lần để Laragon tự tạo virtual host `http://moodlap.test`.
3. **Cấu hình kết nối MySQL (nếu cần)**:
   - Mặc định [app/config/database.php](app/config/database.php) sử dụng cấu hình mặc định của Laragon:
     - Host: `127.0.0.1` (cổng `3306`)
     - User: `root`
     - Password: *(để trống)*
     - Database: `moodlap`
   - Nếu MySQL của bạn đặt mật khẩu hoặc cổng khác, có thể sửa trực tiếp trong `app/config/database.php` hoặc đặt các biến môi trường `MOODLAP_DB_HOST`, `MOODLAP_DB_PORT`, `MOODLAP_DB_USER`, `MOODLAP_DB_PASS`, `MOODLAP_DB_NAME`.
4. **Khởi tạo Database**:
   - **Tự động (khuyên dùng)**: Chỉ cần mở trình duyệt truy cập ứng dụng lần đầu, MoodLAP sẽ tự động tạo database `moodlap`, khởi tạo 12 bảng và tạo sẵn tài khoản mặc định (`student` / `1`).
   - **Thủ công (tùy chọn)**: Mở HeidiSQL / phpMyAdmin trong Laragon và import file [`database/moodlap.sql`](database/moodlap.sql).

### Bước 4: Truy cập và đăng nhập

Mở trình duyệt tại:
- `http://moodlap.test` (khi dùng Virtual Host của Laragon)
- hoặc `http://localhost/moodlap` (khi tạo Junction vào `www\moodlap`)

Tài khoản mặc định:
- **Username**: `student`
- **Password**: `1`
- *(Hoặc bấm **Đăng ký** để tạo tài khoản người học mới.)*

> **Mẹo sử dụng nhanh**: Sau khi đăng nhập, gạt công tắc **Chế độ ôn tập (Study Mode)** ở góc phải thanh điều hướng để mở khóa **Không gian tự học**, **Ngân hàng câu hỏi**, **Đồng hồ Pomodoro & Quiz Pacing** và **Làm lại câu hỏi sai**.

## Xử lý sự cố thường gặp

- **Lỗi `SQLSTATE[HY000] [2002]`**: MySQL trong Laragon chưa chạy. Hãy mở Laragon và bấm **Start All**.
- **Truy cập `http://moodlap.test` báo không tìm thấy trang**: Vào Laragon → **Menu → Apache → Reload** (hoặc Stop / Start All) và đảm bảo đã có Junction `laragon\www\moodlap` trỏ đúng vào thư mục `public`.
- **Lỗi font tiếng Việt khi mở file CSV bằng Excel**: Các file CSV mẫu/xuất từ MoodLAP đều có sẵn **UTF-8 BOM** để Excel hiển thị tiếng Việt chính xác.
- **Không thấy nút Tạo câu hỏi / Đồng hồ Pomodoro**: Hãy chắc chắn bạn đã gạt bật công tắc **Chế độ ôn tập** trên thanh điều hướng trên cùng.
- **Tự động cập nhật từ GitHub báo không tìm thấy `git`**: Đảm bảo Git đã có trong `PATH` của Windows/Laragon hoặc đặt biến môi trường `MOODLAP_GIT_BIN` trỏ tới đường dẫn file `git.exe`. Nếu bạn đang có thay đổi cục bộ chưa commit, hãy commit/stash trước khi bấm **Cập nhật ngay**.

## Cấu trúc thư mục

```text
moodlap/
├── app/
│   ├── config/
│   │   └── database.php          # Kết nối PDO MySQL (tự tạo DB, schema & migration)
│   ├── core/
│   │   ├── bootstrap.php         # Session, CSRF, base_url, helper
│   │   ├── auth.php              # Đăng nhập, Study Mode
│   │   ├── lang.php              # Song ngữ VI / EN (177+ chuỗi)
│   │   ├── qbank_io.php          # Parser & Exporter Moodle XML / GIFT
│   │   ├── quiz_engine.php       # Chấm điểm single / multiple (từng phần) / truefalse & auto-save
│   │   ├── retry_engine.php      # Làm lại câu sai độc lập (multi-round) & auto-save
│   │   ├── studytime_engine.php  # Thống kê thời gian học Ngày / Tuần / Tháng
│   │   └── updater.php           # Kiểm tra & cập nhật mã nguồn từ GitHub (git pull --ff-only)
│   └── views/layouts/            # header.php & footer.php (Boost navbar + Pomodoro + Tracker + Updater)
├── database/
│   ├── moodlap.sql               # Lược đồ 12 bảng MySQL
│   ├── seed.php                  # Tạo tài khoản mặc định (student / 1) & danh mục trống
│   └── samples/                  # 4 file mẫu import (XML, GIFT, JSON, CSV)
└── public/                       # Document root (symlink tới laragon\www\moodlap)
    ├── api/                      # studytime.php, retry_check.php, attempt_autosave.php, retry_autosave.php, updater.php
    ├── assets/                   # css (boost-ilap, studytimer, studytime) & js (studytimer, tracker, updater)
    ├── dashboard.php             # Trang /my (Timeline + Biểu đồ cột thời gian học)
    ├── courses.php               # Danh sách bài kiểm tra
    ├── space.php                 # Không gian tự học cá nhân
    ├── qbank.php                 # Ngân hàng câu hỏi chuẩn Moodle Boost + AI Helper
    ├── quiz_edit.php             # Cài đặt Quiz (accordion)
    ├── quiz_questions.php        # Chỉnh sửa câu hỏi trong Quiz (+ Add, Random, Shuffle)
    ├── quiz_view.php             # Tổng quan Quiz + Biểu đồ đường điểm số
    ├── quiz_attempt.php          # Làm bài Quiz + Auto-save + Quiz Pacing + Study Time Tracker
    ├── quiz_summary.php          # Tóm tắt trước khi nộp bài
    ├── quiz_review.php           # Xem lại bài làm + Bộ lọc Đúng/Sai/Chưa làm + Biểu đồ tròn + Thẻ làm lại câu sai
    ├── retry_start.php           # Tạo phiên làm lại câu sai
    ├── retry_attempt.php         # Làm bài luyện tập lại câu sai (Auto-save + Check tức thì)
    └── retry_history.php         # Lịch sử luyện tập lại câu sai
```

## Nguồn kế thừa

Dự án kế thừa ý tưởng, giao diện Boost/ILAP và 7 phân hệ tính năng từ:
- [Hieu-NM17/moodle](https://github.com/Hieu-NM17/moodle) (Báo cáo BTL Môn Mã nguồn mở – Nhóm 06)
