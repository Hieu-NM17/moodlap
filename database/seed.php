<?php
declare(strict_types=1);

/**
 * Seeds only the default learner account (student / 1) and an empty personal Question Bank category.
 * No sample quizzes, sample questions, or fake history are inserted.
 */
function moodlap_seed_demo_data(PDO $pdo): void
{
    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $pdo->beginTransaction();
    try {
        // Default learner account: student / 1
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

        // Empty default personal Question Bank category
        $stmtPersonalCat = $pdo->prepare('INSERT INTO question_categories (user_id, name, description) VALUES (?, ?, ?)');
        $stmtPersonalCat->execute([$demoUserId, 'Ngân hàng câu hỏi của tôi', 'Danh mục mặc định trong Không gian tự học cá nhân']);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
