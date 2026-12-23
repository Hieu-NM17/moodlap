<?php
declare(strict_types=1);

/**
 * Seeds initial demo user, sample courses/quizzes (including single, multiple with partial credit,
 * true/false, and a hidden-answers quiz for testing retry guard), plus sample history for charts.
 */
function moodlap_seed_demo_data(PDO $pdo): void
{
    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $pdo->beginTransaction();
    try {
        // 1. Demo learner account: student / 1
        $stmtUser = $pdo->prepare(
            'INSERT INTO users (username, email, password_hash, fullname, study_mode, lang)
             VALUES (?, ?, ?, ?, 0, ?)'
        );
        $stmtUser->execute([
            'student',
            'student@moodlap.local',
            password_hash('1', PASSWORD_DEFAULT),
            'student',
            'vi',
        ]);
        $demoUserId = (int) $pdo->lastInsertId();

        // 2. Shared sample question categories (user_id = NULL)
        $stmtCat = $pdo->prepare('INSERT INTO question_categories (user_id, name, description) VALUES (NULL, ?, ?)');
        $stmtCat->execute(['Mã nguồn mở & Moodle', 'Ngân hàng câu hỏi ôn tập môn Phần mềm Mã nguồn mở']);
        $catOss = (int) $pdo->lastInsertId();

        $stmtCat->execute(['Phát triển ứng dụng Web', 'Câu hỏi trắc nghiệm PHP, MySQL, HTML/CSS/JS và bảo mật web']);
        $catWeb = (int) $pdo->lastInsertId();

        // Personal category for demo user
        $stmtPersonalCat = $pdo->prepare('INSERT INTO question_categories (user_id, name, description) VALUES (?, ?, ?)');
        $stmtPersonalCat->execute([$demoUserId, 'Ngân hàng câu hỏi của tôi', 'Danh mục mặc định trong Không gian tự học cá nhân']);

        // Helper to insert a question + options
        $insertQuestion = function (?int $userId, int $catId, string $qtype, string $text, string $explanation, array $options) use ($pdo): int {
            $stmtQ = $pdo->prepare(
                'INSERT INTO questions (user_id, category_id, qtype, question_text, explanation, default_mark)
                 VALUES (?, ?, ?, ?, ?, 1.00)'
            );
            $stmtQ->execute([$userId, $catId, $qtype, $text, $explanation]);
            $qid = (int) $pdo->lastInsertId();

            $stmtO = $pdo->prepare(
                'INSERT INTO question_options (question_id, option_text, is_correct, sort_order) VALUES (?, ?, ?, ?)'
            );
            foreach ($options as $idx => $opt) {
                $stmtO->execute([$qid, $opt[0], $opt[1] ? 1 : 0, $idx + 1]);
            }
            return $qid;
        };

        // 3. Questions for Quiz 1: Ôn tập Phần mềm Mã nguồn mở (8 questions: single, multiple, truefalse)
        $ossQids = [];
        $ossQids[] = $insertQuestion(null, $catOss, 'single',
            'Moodle được phát hành chính thức theo giấy phép mã nguồn mở nào?',
            'Moodle được phát hành theo giấy phép GNU General Public License phiên bản 3 (GNU GPLv3), thuộc nhóm copyleft mạnh.',
            [
                ['GNU General Public License v3 (GNU GPLv3)', true],
                ['MIT License', false],
                ['Apache License 2.0', false],
                ['BSD 3-Clause License', false],
            ]
        );
        $ossQids[] = $insertQuestion(null, $catOss, 'single',
            'Trong Moodle, kỹ thuật Pomodoro tiêu chuẩn chia mỗi chu kỳ học tập mặc định như thế nào?',
            'Chu kỳ Pomodoro tiêu chuẩn do Francesco Cirillo đề xuất là 25 phút tập trung học xen kẽ 5 phút nghỉ ngơi.',
            [
                ['25 phút học – 5 phút nghỉ', true],
                ['15 phút học – 15 phút nghỉ', false],
                ['45 phút học – 2 phút nghỉ', false],
                ['60 phút học – 30 phút nghỉ', false],
            ]
        );
        $ossQids[] = $insertQuestion(null, $catOss, 'multiple',
            'Chọn TẤT CẢ các cơ chế mở rộng chuẩn của Moodle giúp phát triển tính năng mà không sửa mã nguồn lõi (Moodle Core):',
            'Child Theme kế thừa Boost, Local Plugin và Hooks API (PSR-14) đều là cơ chế mở rộng chính thức không sửa Core.',
            [
                ['Child Theme kế thừa Theme Boost', true],
                ['Local Plugin (public/local/*)', true],
                ['Hooks API chuẩn PSR-14 (db/hooks.php)', true],
                ['Chỉnh sửa trực tiếp các tệp trong public/mod/quiz/', false],
            ]
        );
        $ossQids[] = $insertQuestion(null, $catOss, 'truefalse',
            'Khi người học sử dụng chức năng Làm lại câu hỏi sai (Quiz Retry), điểm số và số lượt làm bài gốc trong bảng điểm sẽ bị ghi đè.',
            'Sai. Phiên làm lại câu sai tách biệt hoàn toàn khỏi bảng lượt làm bài gốc và không làm thay đổi điểm số hay số lần làm bài gốc.',
            [
                ['Đúng', false],
                ['Sai', true],
            ]
        );
        $ossQids[] = $insertQuestion(null, $catOss, 'single',
            'Trong plugin theo dõi thời gian học (local_calculatestudytime), bộ đếm sẽ tự động TẠM DỪNG trong trường hợp nào sau đây?',
            'Tracker dừng đếm khi ẩn/chuyển tab (Page Visibility API), khi đang trong giờ nghỉ Break của Pomodoro, hoặc khi không thao tác quá 60 giây.',
            [
                ['Khi chuyển sang tab khác, đang trong giờ nghỉ Break, hoặc không thao tác quá 60 giây', true],
                ['Ngay sau khi người học vừa bấm chuột chọn một đáp án', false],
                ['Chỉ khi người dùng tắt trình duyệt hoàn toàn', false],
                ['Không bao giờ tạm dừng cho tới khi nộp bài', false],
            ]
        );
        $ossQids[] = $insertQuestion(null, $catOss, 'multiple',
            'Những Web API phía trình duyệt nào được plugin Đồng hồ học tập (local_studytimer) sử dụng? (Chọn nhiều đáp án)',
            'local_studytimer dùng localStorage/sessionStorage (Web Storage API), Web Audio API phát chuông 3 nốt và Pointer Events để kéo-thả/resize.',
            [
                ['Web Storage API (localStorage & sessionStorage)', true],
                ['Web Audio API (phát chuông kết thúc phiên)', true],
                ['Pointer Events (kéo-thả và thay đổi kích thước popup)', true],
                ['WebRTC PeerConnection API', false],
            ]
        );
        $ossQids[] = $insertQuestion(null, $catOss, 'single',
            'Trong tính năng kiểm soát nhịp độ làm bài (Quiz Pacing), mức cảnh báo màu vàng và màu đỏ được kích hoạt ở ngưỡng nào của mục tiêu giây/câu?',
            'Quiz Pacing đổi màu vàng cam ở ngưỡng 80% và đổi màu đỏ kèm thông báo nhắc nhở (toast) khi đạt 100% thời gian mục tiêu.',
            [
                ['Vàng ở 80%, đỏ kèm thông báo ở 100%', true],
                ['Vàng ở 50%, đỏ ở 75%', false],
                ['Vàng ở 90%, đỏ ở 150%', false],
                ['Chỉ cảnh báo một lần khi hết giờ cả bài thi', false],
            ]
        );
        $ossQids[] = $insertQuestion(null, $catOss, 'truefalse',
            'Trang xem lại bài làm (Review) trong hệ thống ILAP hiển thị Biểu đồ tròn vành khuyên (Doughnut Chart) thống kê số câu đúng/sai ngay bên cạnh bảng tóm tắt kết quả.',
            'Đúng. Biểu đồ tròn vành khuyên được đặt bên phải bảng tóm tắt kết quả kèm tỷ lệ phần trăm và liên kết xem bảng số liệu.',
            [
                ['Đúng', true],
                ['Sai', false],
            ]
        );

        // 4. Questions for Quiz 2: Ôn tập Phát triển Ứng dụng Web (6 questions)
        $webQids = [];
        $webQids[] = $insertQuestion(null, $catWeb, 'single',
            'Biện pháp chuẩn và hiệu quả nhất để phòng chống lỗ hổng SQL Injection trong PHP khi truy vấn MySQL là gì?',
            'Sử dụng Prepared Statements với tham số ràng buộc (PDO hoặc MySQLi bind_param) tách biệt cấu trúc lệnh SQL và dữ liệu người dùng.',
            [
                ['Sử dụng Prepared Statements với tham số ràng buộc (Parameterized Queries)', true],
                ['Chỉ kiểm tra độ dài chuỗi đầu vào bằng JavaScript', false],
                ['Nối chuỗi trực tiếp bằng dấu chấm (.) trong câu lệnh SQL', false],
                ['Đổi tên bảng cơ sở dữ liệu thành tên khó đoán', false],
            ]
        );
        $webQids[] = $insertQuestion(null, $catWeb, 'single',
            'Để phòng chống tấn công CSRF (Cross-Site Request Forgery) trên các biểu mẫu POST, ứng dụng web cần làm gì?',
            'Sinh mã token ngẫu nhiên gắn với phiên làm việc (như sesskey / CSRF token) và xác thực bắt buộc phía máy chủ khi nhận yêu cầu POST.',
            [
                ['Kèm mã xác thực phiên (CSRF token / sesskey) và kiểm tra phía máy chủ', true],
                ['Chuyển toàn bộ biểu mẫu sang phương thức GET', false],
                ['Tắt hoàn toàn cookie trên trình duyệt', false],
                ['Chỉ sử dụng thuộc tính placeholder trong thẻ input', false],
            ]
        );
        $webQids[] = $insertQuestion(null, $catWeb, 'multiple',
            'Chọn các trạng thái HTTP thuộc nhóm thành công (2xx) hoặc chuyển hướng (3xx):',
            '200 OK và 201 Created thuộc nhóm 2xx; 302 Found thuộc nhóm 3xx; 403 Forbidden thuộc nhóm lỗi phía client (4xx).',
            [
                ['200 OK', true],
                ['302 Found', true],
                ['403 Forbidden', false],
                ['500 Internal Server Error', false],
            ]
        );
        $webQids[] = $insertQuestion(null, $catWeb, 'truefalse',
            'Hàm htmlspecialchars() trong PHP giúp mã hóa các ký tự đặc biệt HTML (<, >, ", \') để phòng chống lỗ hổng XSS khi xuất dữ liệu ra trình duyệt.',
            'Đúng. Encode đầu ra theo đúng ngữ cảnh HTML là lớp phòng thủ cốt lõi chống Cross-Site Scripting (XSS).',
            [
                ['Đúng', true],
                ['Sai', false],
            ]
        );
        $webQids[] = $insertQuestion(null, $catWeb, 'single',
            'Bộ mã hóa ký tự (charset) nào của MySQL được khuyến nghị để lưu trữ đầy đủ tiếng Việt có dấu và biểu tượng Emoji?',
            'utf8mb4 hỗ trợ đầy đủ 4 byte theo chuẩn Unicode, lưu được cả tiếng Việt lẫn emoji.',
            [
                ['utf8mb4', true],
                ['latin1', false],
                ['ascii', false],
                ['cp1252', false],
            ]
        );
        $webQids[] = $insertQuestion(null, $catWeb, 'single',
            'Sự kiện nào của trình duyệt cho phép đồng bộ dữ liệu localStorage theo thời gian thực giữa nhiều tab cùng mở một trang web?',
            'Sự kiện window "storage" được trình duyệt tự động phát tới các tab khác cùng origin khi localStorage thay đổi.',
            [
                ['window.addEventListener("storage", ...)', true],
                ['document.addEventListener("resize", ...)', false],
                ['window.addEventListener("beforeprint", ...)', false],
                ['document.addEventListener("dblclick", ...)', false],
            ]
        );

        // 5. Create 3 sample quizzes (including 1 with allow_review_answers = 0 to test TC-5!)
        $stmtQuiz = $pdo->prepare(
            'INSERT INTO quizzes (user_id, course_name, title, description, time_limit_minutes, max_grade, allow_review_answers, shuffle_options, due_date)
             VALUES (NULL, ?, ?, ?, ?, ?, ?, 1, ?)'
        );

        $due1 = date('Y-m-d H:i:s', strtotime('+3 days 23:59:00'));
        $due2 = date('Y-m-d H:i:s', strtotime('+7 days 23:59:00'));
        $due3 = date('Y-m-d H:i:s', strtotime('+10 days 23:59:00'));

        $stmtQuiz->execute([
            'Môn Mã nguồn mở (Nhóm 06)',
            'Bài trắc nghiệm ôn tập Chương 1–3: Moodle & ILAP',
            'Đề ôn tập gồm 8 câu hỏi trắc nghiệm (1 đáp án, nhiều đáp án có chấm điểm một phần, Đúng/Sai) về kiến trúc Moodle, Pomodoro, Quiz Retry và thống kê học tập.',
            15,
            10.00,
            1,
            $due1,
        ]);
        $quizOssId = (int) $pdo->lastInsertId();

        $stmtQuiz->execute([
            'Phát triển ứng dụng Web',
            'Kiểm tra nhanh PHP, MySQL & Bảo mật Web',
            'Bộ đề 6 câu hỏi trọng tâm về Prepared Statements, CSRF, XSS, HTTP Status và Web Storage API.',
            10,
            10.00,
            1,
            $due2,
        ]);
        $quizWebId = (int) $pdo->lastInsertId();

        $stmtQuiz->execute([
            'Môn Mã nguồn mở (Nhóm 06)',
            'Đề thi thử (Ẩn đáp án khi xem lại)',
            'Bài kiểm tra mô phỏng trường hợp giảng viên chưa cho phép xem đáp án đúng sau khi nộp bài (dùng để kiểm chứng quy tắc bảo vệ đáp án của Quiz Retry).',
            10,
            10.00,
            0,
            $due3,
        ]);
        $quizLockedId = (int) $pdo->lastInsertId();

        $stmtQQ = $pdo->prepare('INSERT INTO quiz_questions (quiz_id, question_id, sort_order, mark) VALUES (?, ?, ?, 1.00)');
        foreach ($ossQids as $idx => $qid) {
            $stmtQQ->execute([$quizOssId, $qid, $idx + 1]);
        }
        foreach ($webQids as $idx => $qid) {
            $stmtQQ->execute([$quizWebId, $qid, $idx + 1]);
        }
        foreach (array_slice($ossQids, 0, 4) as $idx => $qid) {
            $stmtQQ->execute([$quizLockedId, $qid, $idx + 1]);
        }

        // 6. Seed 2 finished attempts on Quiz 1 for demo user so Line Chart & Pie Chart & Retry work immediately!
        $getOpts = $pdo->prepare('SELECT id, is_correct FROM question_options WHERE question_id = ? ORDER BY sort_order ASC');

        // Attempt 1: 4 correct, 4 wrong -> 5.00 / 10.00
        $stmtAtt = $pdo->prepare(
            'INSERT INTO quiz_attempts (quiz_id, user_id, attempt_number, status, sum_marks, max_marks, scaled_grade, started_at, finished_at)
             VALUES (?, ?, ?, "finished", ?, ?, ?, ?, ?)'
        );
        $t1Start = date('Y-m-d H:i:s', strtotime('-2 days 14:10:00'));
        $t1End   = date('Y-m-d H:i:s', strtotime('-2 days 14:22:00'));
        $stmtAtt->execute([$quizOssId, $demoUserId, 1, 4.0, 8.0, 5.00, $t1Start, $t1End]);
        $att1Id = (int) $pdo->lastInsertId();

        // Attempt 2: 6 correct, 2 wrong -> 7.50 / 10.00 (leaving 2 wrong questions ready to test Quiz Retry!)
        $t2Start = date('Y-m-d H:i:s', strtotime('-1 days 20:05:00'));
        $t2End   = date('Y-m-d H:i:s', strtotime('-1 days 20:16:00'));
        $stmtAtt->execute([$quizOssId, $demoUserId, 2, 6.0, 8.0, 7.50, $t2Start, $t2End]);
        $att2Id = (int) $pdo->lastInsertId();

        $stmtAns = $pdo->prepare(
            'INSERT INTO quiz_attempt_answers
             (attempt_id, question_id, slot_order, option_order_json, selected_options_json, is_flagged, state, mark_earned, max_mark)
             VALUES (?, ?, ?, ?, ?, 0, ?, ?, 1.0000)'
        );

        foreach ($ossQids as $idx => $qid) {
            $getOpts->execute([$qid]);
            $opts = $getOpts->fetchAll();
            $optIds = array_map(fn($o) => (int) $o['id'], $opts);
            $correctIds = array_values(array_map(fn($o) => (int) $o['id'], array_filter($opts, fn($o) => (int) $o['is_correct'] === 1)));
            $wrongIds = array_values(array_map(fn($o) => (int) $o['id'], array_filter($opts, fn($o) => (int) $o['is_correct'] === 0)));

            // Attempt 1: first 4 correct, last 4 wrong
            $a1Correct = $idx < 4;
            $a1Sel = $a1Correct ? $correctIds : (isset($wrongIds[0]) ? [$wrongIds[0]] : []);
            $stmtAns->execute([
                $att1Id, $qid, $idx + 1,
                json_encode($optIds),
                json_encode($a1Sel),
                $a1Correct ? 'correct' : 'incorrect',
                $a1Correct ? 1.0 : 0.0,
            ]);

            // Attempt 2: first 6 correct, last 2 wrong (1 wrong + 1 unanswered)
            if ($idx < 6) {
                $stmtAns->execute([$att2Id, $qid, $idx + 1, json_encode($optIds), json_encode($correctIds), 'correct', 1.0]);
            } elseif ($idx === 6) {
                $stmtAns->execute([$att2Id, $qid, $idx + 1, json_encode($optIds), json_encode([$wrongIds[0]]), 'incorrect', 0.0]);
            } else {
                $stmtAns->execute([$att2Id, $qid, $idx + 1, json_encode($optIds), json_encode([]), 'unanswered', 0.0]);
            }
        }

        // 7. Seed realistic Study Time records over the past 5 days + today so Day/Week/Month bar chart looks vivid immediately
        $stmtDaily = $pdo->prepare(
            'INSERT INTO study_time_daily (user_id, quiz_id, study_date, duration_seconds) VALUES (?, ?, ?, ?)'
        );
        $sampleDays = [
            [date('Y-m-d', strtotime('-4 days')), 1500],
            [date('Y-m-d', strtotime('-3 days')), 2400],
            [date('Y-m-d', strtotime('-2 days')), 1860],
            [date('Y-m-d', strtotime('-1 days')), 2700],
            [date('Y-m-d'), 960],
        ];
        foreach ($sampleDays as [$d, $sec]) {
            $stmtDaily->execute([$demoUserId, $quizOssId, $d, $sec]);
        }

        $stmtHourly = $pdo->prepare(
            'INSERT INTO study_time_hourly (user_id, study_date, hour_slot, duration_seconds)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE duration_seconds = duration_seconds + VALUES(duration_seconds)'
        );
        $today = date('Y-m-d');
        $currentHour = (int) date('G');
        $earlierHour = $currentHour >= 4 ? ($currentHour - 4) : ($currentHour + 4);
        $stmtHourly->execute([$demoUserId, $today, $earlierHour, 420]);
        $stmtHourly->execute([$demoUserId, $today, $currentHour, 540]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
