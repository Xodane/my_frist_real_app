<?php
/**
 * includes/quran_functions.php
 * ---------------------------------------------------------------------
 * Reusable Quran Progress Module logic — shared by admin/ and teacher/
 * pages. Include this AFTER ../includes/auth.php and ../db.php.
 */

/** The 114 Surahs in Mushaf order, 1-indexed to match current_surah. */
function quranSurahs(): array
{
    return [
        1 => 'الفاتحة', 2 => 'البقرة', 3 => 'آل عمران', 4 => 'النساء', 5 => 'المائدة',
        6 => 'الأنعام', 7 => 'الأعراف', 8 => 'الأنفال', 9 => 'التوبة', 10 => 'يونس',
        11 => 'هود', 12 => 'يوسف', 13 => 'الرعد', 14 => 'إبراهيم', 15 => 'الحجر',
        16 => 'النحل', 17 => 'الإسراء', 18 => 'الكهف', 19 => 'مريم', 20 => 'طه',
        21 => 'الأنبياء', 22 => 'الحج', 23 => 'المؤمنون', 24 => 'النور', 25 => 'الفرقان',
        26 => 'الشعراء', 27 => 'النمل', 28 => 'القصص', 29 => 'العنكبوت', 30 => 'الروم',
        31 => 'لقمان', 32 => 'السجدة', 33 => 'الأحزاب', 34 => 'سبأ', 35 => 'فاطر',
        36 => 'يس', 37 => 'الصافات', 38 => 'ص', 39 => 'الزمر', 40 => 'غافر',
        41 => 'فصلت', 42 => 'الشورى', 43 => 'الزخرف', 44 => 'الدخان', 45 => 'الجاثية',
        46 => 'الأحقاف', 47 => 'محمد', 48 => 'الفتح', 49 => 'الحجرات', 50 => 'ق',
        51 => 'الذاريات', 52 => 'الطور', 53 => 'النجم', 54 => 'القمر', 55 => 'الرحمن',
        56 => 'الواقعة', 57 => 'الحديد', 58 => 'المجادلة', 59 => 'الحشر', 60 => 'الممتحنة',
        61 => 'الصف', 62 => 'الجمعة', 63 => 'المنافقون', 64 => 'التغابن', 65 => 'الطلاق',
        66 => 'التحريم', 67 => 'الملك', 68 => 'القلم', 69 => 'الحاقة', 70 => 'المعارج',
        71 => 'نوح', 72 => 'الجن', 73 => 'المزمل', 74 => 'المدثر', 75 => 'القيامة',
        76 => 'الإنسان', 77 => 'المرسلات', 78 => 'النبأ', 79 => 'النازعات', 80 => 'عبس',
        81 => 'التكوير', 82 => 'الانفطار', 83 => 'المطففين', 84 => 'الانشقاق', 85 => 'البروج',
        86 => 'الطارق', 87 => 'الأعلى', 88 => 'الغاشية', 89 => 'الفجر', 90 => 'البلد',
        91 => 'الشمس', 92 => 'الليل', 93 => 'الضحى', 94 => 'الشرح', 95 => 'التين',
        96 => 'العلق', 97 => 'القدر', 98 => 'البينة', 99 => 'الزلزلة', 100 => 'العاديات',
        101 => 'القارعة', 102 => 'التكاثر', 103 => 'العصر', 104 => 'الهمزة', 105 => 'الفيل',
        106 => 'قريش', 107 => 'الماعون', 108 => 'الكوثر', 109 => 'الكافرون', 110 => 'النصر',
        111 => 'المسد', 112 => 'الإخلاص', 113 => 'الفلق', 114 => 'الناس',
    ];
}

/** Grade scale used for each daily Quran session. */
function quranGrades(): array
{
    return ['ممتاز', 'جيد جدا', 'جيد', 'مقبول', 'ضعيف'];
}

/** Badge CSS class per grade, for consistent visual feedback. */
function quranGradeBadge(?string $grade): string
{
    switch ($grade) {
        case 'ممتاز':    return 'badge-excellent';
        case 'جيد جدا':  return 'badge-verygood';
        case 'جيد':      return 'badge-good';
        case 'مقبول':    return 'badge-fair';
        case 'ضعيف':     return 'badge-weak';
        default:          return 'badge-none';
    }
}

/**
 * Get a student's Current Progress snapshot. Returns null if no
 * snapshot exists yet (student has never had a Quran entry recorded).
 */
function getCurrentProgress(PDO $conn, int $student_id): ?array
{
    $stmt = $conn->prepare("SELECT * FROM quran_current_progress WHERE student_id = ?");
    $stmt->execute([$student_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Record one Digital Quran Notebook entry:
 *   1. INSERT a new immutable row into quran_progress_history
 *      (never update an existing history row — this is a permanent log).
 *   2. Overwrite quran_current_progress with the latest position
 *      (this table always reflects "where the student is right now").
 * Runs inside a transaction so both halves succeed or fail together.
 */
function saveQuranEntry(PDO $conn, array $data): int
{
    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare("
            INSERT INTO quran_progress_history
                (student_id, class_id, record_date,
                 sabqi, sabqi_manzil, manzil, grade, teacher_notes,
                 current_surah, current_ayah, current_juz, completed_juz,
                 recorded_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $data['student_id'], $data['class_id'], $data['record_date'],
            $data['sabqi'] ?: null, $data['sabqi_manzil'] ?: null, $data['manzil'] ?: null,
            $data['grade'] ?: null, $data['teacher_notes'] ?: null,
            $data['current_surah'] ?: null, $data['current_ayah'] ?: null,
            $data['current_juz'] ?: null, $data['completed_juz'] ?: 0,
            $data['recorded_by'],
        ]);
        $history_id = (int) $conn->lastInsertId();

        $stmt = $conn->prepare("
            INSERT INTO quran_current_progress
                (student_id, current_surah, current_ayah, current_juz, completed_juz, last_updated_at)
            VALUES (?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                current_surah = VALUES(current_surah),
                current_ayah = VALUES(current_ayah),
                current_juz = VALUES(current_juz),
                completed_juz = VALUES(completed_juz),
                last_updated_at = NOW()
        ");
        $stmt->execute([
            $data['student_id'], $data['current_surah'] ?: null, $data['current_ayah'] ?: null,
            $data['current_juz'] ?: null, $data['completed_juz'] ?: 0,
        ]);

        $conn->commit();
        return $history_id;
    } catch (PDOException $e) {
        $conn->rollBack();
        throw $e;
    }
}