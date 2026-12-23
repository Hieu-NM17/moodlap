<?php
declare(strict_types=1);

/**
 * Study Time Tracking & Analytics Engine (faithful port of local_calculatestudytime).
 * Records active quiz study seconds into daily + hourly tables and builds Day/Week/Month SVG bar data.
 */

function record_study_time_seconds(int $userId, int $seconds, int $quizId = 0): array
{
    $seconds = max(0, min(120, $seconds));
    if ($seconds >= 1) {
        $today = date('Y-m-d');
        $hour = (int) date('G');
        $pdo = db();

        $stmtDaily = $pdo->prepare(
            'INSERT INTO study_time_daily (user_id, quiz_id, study_date, duration_seconds)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE duration_seconds = duration_seconds + VALUES(duration_seconds)'
        );
        $stmtDaily->execute([$userId, max(0, $quizId), $today, $seconds]);

        $stmtHourly = $pdo->prepare(
            'INSERT INTO study_time_hourly (user_id, study_date, hour_slot, duration_seconds)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE duration_seconds = duration_seconds + VALUES(duration_seconds)'
        );
        $stmtHourly->execute([$userId, $today, $hour, $seconds]);
    }

    return get_study_time_kpi($userId);
}

function format_study_hm(int $totalSeconds): string
{
    $totalSeconds = max(0, $totalSeconds);
    $hours = intdiv($totalSeconds, 3600);
    $minutes = intdiv($totalSeconds % 3600, 60);
    if ($hours > 0) {
        return sprintf('%dh %dm', $hours, $minutes);
    }
    if ($minutes > 0) {
        return sprintf('%dm', $minutes);
    }
    return sprintf('%ds', $totalSeconds);
}

function format_study_colon(int $totalSeconds): string
{
    $totalSeconds = max(0, $totalSeconds);
    $hours = intdiv($totalSeconds, 3600);
    $minutes = intdiv($totalSeconds % 3600, 60);
    return sprintf('%02d : %02d', $hours, $minutes);
}

function get_study_time_kpi(int $userId): array
{
    $stmt = db()->prepare('SELECT COALESCE(SUM(duration_seconds), 0) FROM study_time_daily WHERE user_id = ?');
    $stmt->execute([$userId]);
    $totalAll = (int) $stmt->fetchColumn();

    return [
        'totalall' => $totalAll,
        'totalallcolon' => format_study_colon($totalAll),
        'totalallformatted' => format_study_hm($totalAll),
    ];
}

/**
 * Build bar chart dataset for Day (6x4h buckets), Week (Mon-Sun), or Month (Week 1-4/5).
 */
function get_study_time_bar_chart(int $userId, string $period = 'week'): array
{
    $period = in_array($period, ['day', 'week', 'month'], true) ? $period : 'week';
    $lang = current_lang();
    $bars = [];

    if ($period === 'day') {
        $today = date('Y-m-d');
        $stmt = db()->prepare(
            'SELECT hour_slot, SUM(duration_seconds) AS sec
             FROM study_time_hourly
             WHERE user_id = ? AND study_date = ?
             GROUP BY hour_slot'
        );
        $stmt->execute([$userId, $today]);
        $byHour = [];
        foreach ($stmt->fetchAll() as $row) {
            $byHour[(int) $row['hour_slot']] = (int) $row['sec'];
        }

        $buckets = [
            ['00-04h', 0, 3],
            ['04-08h', 4, 7],
            ['08-12h', 8, 11],
            ['12-16h', 12, 15],
            ['16-20h', 16, 19],
            ['20-24h', 20, 23],
        ];

        foreach ($buckets as [$label, $hStart, $hEnd]) {
            $sec = 0;
            for ($h = $hStart; $h <= $hEnd; $h++) {
                $sec += $byHour[$h] ?? 0;
            }
            $bars[] = [
                'label' => $label,
                'seconds' => $sec,
                'minutes' => round($sec / 60, 1),
                'formatted' => format_study_hm($sec),
            ];
        }
    } elseif ($period === 'week') {
        // Monday -> Sunday of current ISO week
        $mondayTs = strtotime('monday this week');
        $sundayTs = strtotime('sunday this week');
        $stmt = db()->prepare(
            'SELECT study_date, SUM(duration_seconds) AS sec
             FROM study_time_daily
             WHERE user_id = ? AND study_date BETWEEN ? AND ?
             GROUP BY study_date'
        );
        $stmt->execute([$userId, date('Y-m-d', $mondayTs), date('Y-m-d', $sundayTs)]);
        $byDate = [];
        foreach ($stmt->fetchAll() as $row) {
            $byDate[$row['study_date']] = (int) $row['sec'];
        }

        $dayLabels = $lang === 'en'
            ? ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']
            : ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];

        for ($i = 0; $i < 7; $i++) {
            $d = date('Y-m-d', strtotime("+$i days", $mondayTs));
            $sec = $byDate[$d] ?? 0;
            $bars[] = [
                'label' => $dayLabels[$i],
                'seconds' => $sec,
                'minutes' => round($sec / 60, 1),
                'formatted' => format_study_hm($sec),
            ];
        }
    } else {
        // Month: Weeks 1..4/5 of current month
        $firstDay = date('Y-m-01');
        $lastDay = date('Y-m-t');
        $daysInMonth = (int) date('t');

        $stmt = db()->prepare(
            'SELECT study_date, SUM(duration_seconds) AS sec
             FROM study_time_daily
             WHERE user_id = ? AND study_date BETWEEN ? AND ?
             GROUP BY study_date'
        );
        $stmt->execute([$userId, $firstDay, $lastDay]);
        $byDayNum = [];
        foreach ($stmt->fetchAll() as $row) {
            $dayNum = (int) substr($row['study_date'], 8, 2);
            $byDayNum[$dayNum] = (int) $row['sec'];
        }

        $weekCount = (int) ceil($daysInMonth / 7);
        for ($w = 1; $w <= $weekCount; $w++) {
            $dStart = ($w - 1) * 7 + 1;
            $dEnd = min($daysInMonth, $w * 7);
            $sec = 0;
            for ($d = $dStart; $d <= $dEnd; $d++) {
                $sec += $byDayNum[$d] ?? 0;
            }
            $label = $lang === 'en' ? "Week $w" : "Tuần $w";
            $bars[] = [
                'label' => $label,
                'seconds' => $sec,
                'minutes' => round($sec / 60, 1),
                'formatted' => format_study_hm($sec),
            ];
        }
    }

    return [
        'period' => $period,
        'bars' => $bars,
    ];
}
