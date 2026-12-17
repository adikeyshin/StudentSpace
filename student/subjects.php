<?php
require_once '../includes/auth.php';
require_once '../config/database.php';

// Получаем ID студента
$stmt = $pdo->prepare(
    "SELECT id FROM students WHERE user_id = ?"
);
$stmt->execute([$_SESSION["user_id"]]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student profile not found.");
}

$studentId = (int) $student["id"];

// Получаем параметры поиска и фильтра
$search = trim($_GET["search"] ?? "");
$semesterFilter = $_GET["semester"] ?? "";

// Проверяем корректность номера семестра
if (
    $semesterFilter !== "" &&
    (!ctype_digit((string) $semesterFilter) ||
     (int) $semesterFilter < 1 ||
     (int) $semesterFilter > 20)
) {
    $semesterFilter = "";
}

// Получаем все предметы студента для списка семестров
$stmt = $pdo->prepare(
    "SELECT DISTINCT subjects.semester
     FROM student_subjects
     INNER JOIN subjects
        ON student_subjects.subject_id = subjects.id
     WHERE student_subjects.student_id = ?
     ORDER BY subjects.semester"
);
$stmt->execute([$studentId]);
$semesters = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Формируем запрос предметов
$sql = "
    SELECT
        subjects.id,
        subjects.subject_name,
        subjects.subject_code,
        subjects.semester,
        subjects.credits,
        subjects.instructor,
        subjects.assessment_type,
        subjects.description,
        subjects.owner_student_id
    FROM student_subjects
    INNER JOIN subjects
        ON student_subjects.subject_id = subjects.id
    WHERE student_subjects.student_id = ?
";

$params = [$studentId];

// Поиск по названию или коду предмета
if ($search !== "") {
    $sql .= "
        AND (
            subjects.subject_name LIKE ?
            OR subjects.subject_code LIKE ?
        )
    ";

    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

// Фильтр по семестру
if ($semesterFilter !== "") {
    $sql .= " AND subjects.semester = ?";
    $params[] = (int) $semesterFilter;
}

$sql .= " ORDER BY subjects.semester, subjects.subject_name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Считаем общее количество предметов и кредитов студента
$stmt = $pdo->prepare(
    "SELECT
        COUNT(subjects.id) AS subject_count,
        COALESCE(SUM(subjects.credits), 0) AS total_credits
     FROM student_subjects
     INNER JOIN subjects
        ON student_subjects.subject_id = subjects.id
     WHERE student_subjects.student_id = ?"
);
$stmt->execute([$studentId]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$totalSubjects = (int) $stats["subject_count"];
$totalCredits = (int) $stats["total_credits"];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Subjects | StudentSpace</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f7f6fc;
            color: #29263a;
        }

        header {
            background: white;
            padding: 20px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 12px rgba(0,0,0,0.04);
        }

        .logo {
            color: #7657d5;
            font-size: 23px;
            font-weight: bold;
        }

        header a {
            color: #7657d5;
            text-decoration: none;
            font-weight: bold;
        }

        main {
            max-width: 1100px;
            margin: 45px auto;
            padding: 0 20px;
        }

        .top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        h1 {
            margin-bottom: 10px;
        }

        .subtitle {
            color: #777;
        }

        .add-button {
            background: #7657d5;
            color: white;
            text-decoration: none;
            padding: 13px 20px;
            border-radius: 10px;
            font-weight: bold;
        }

        .add-button:hover {
            background: #6243bd;
        }

        .stats {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .stat {
            background: white;
            padding: 18px 25px;
            border-radius: 14px;
            min-width: 160px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.04);
        }

        .stat strong {
            display: block;
            color: #7657d5;
            font-size: 25px;
            margin-bottom: 5px;
        }

        .stat span {
            color: #777;
            font-size: 14px;
        }

        .filter-box {
            background: white;
            padding: 22px;
            border-radius: 16px;
            margin-bottom: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.04);
        }

        .filter-box h2 {
            font-size: 19px;
            margin-bottom: 17px;
        }

        .filter-form {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .filter-form input,
        .filter-form select {
            flex: 1;
            min-width: 180px;
            padding: 12px 14px;
            border: 1px solid #ddd;
            border-radius: 9px;
            font-size: 14px;
            outline: none;
        }

        .filter-form input:focus,
        .filter-form select:focus {
            border-color: #7657d5;
        }

        .search-button,
        .reset-button {
            padding: 12px 20px;
            border: none;
            border-radius: 9px;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        .search-button {
            background: #7657d5;
            color: white;
        }

        .search-button:hover {
            background: #6243bd;
        }

        .reset-button {
            background: #eeeaf8;
            color: #7657d5;
        }

        .reset-button:hover {
            background: #e1daf5;
        }

        .results-info {
            color: #777;
            font-size: 14px;
            margin-bottom: 18px;
        }

        .subjects {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .subject-card {
            background: white;
            padding: 25px;
            border-radius: 16px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.04);
        }

        .subject-card h2 {
            color: #7657d5;
            font-size: 20px;
            margin-bottom: 15px;
            line-height: 1.4;
        }

        .semester {
            display: inline-block;
            background: #f0ebff;
            color: #7657d5;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 13px;
            margin-bottom: 15px;
        }

        .description {
            color: #777;
            line-height: 1.6;
            margin-top: 12px;
        }

        .details {
            color: #666;
            font-size: 14px;
            line-height: 1.8;
        }

        .personal-label {
            display: inline-block;
            margin-top: 15px;
            padding: 6px 10px;
            background: #e8f7ed;
            color: #26834b;
            border-radius: 20px;
            font-size: 12px;
        }

        .empty {
            background: white;
            padding: 30px;
            border-radius: 16px;
            color: #777;
            line-height: 1.7;
        }

        @media (max-width: 800px) {
            .subjects {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 550px) {
            .subjects {
                grid-template-columns: 1fr;
            }

            .top {
                align-items: flex-start;
            }

            .filter-form {
                flex-direction: column;
            }

            .filter-form input,
            .filter-form select {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<header>
    <div class="logo">StudentSpace</div>
    <a href="dashboard.php">← Back to Dashboard</a>
</header>

<main>

    <div class="top">
        <div>
            <h1>My Subjects</h1>
            <p class="subtitle">
                Explore your academic courses and semesters.
            </p>
        </div>

        <a href="add_subject.php" class="add-button">
            + Add Subjects
        </a>
    </div>

    <div class="stats">
        <div class="stat">
            <strong><?= $totalSubjects ?></strong>
            <span>My Subjects</span>
        </div>

        <div class="stat">
            <strong><?= $totalCredits ?></strong>
            <span>Total Credits</span>
        </div>
    </div>

    <!-- Search and Filter -->
    <section class="filter-box">

        <h2>Search and Filter Subjects</h2>

        <form method="GET" action="subjects.php" class="filter-form">

            <input
                type="text"
                name="search"
                placeholder="Search by subject name or code..."
                value="<?= htmlspecialchars($search) ?>"
            >

            <select name="semester">
                <option value="">All Semesters</option>

                <?php foreach ($semesters as $semester): ?>
                    <option
                        value="<?= (int) $semester ?>"
                        <?= (string) $semesterFilter === (string) $semester
                            ? "selected"
                            : "" ?>
                    >
                        Semester <?= (int) $semester ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <button type="submit" class="search-button">
                Search
            </button>

            <a href="subjects.php" class="reset-button">
                Reset
            </a>

        </form>

    </section>

    <p class="results-info">
        Showing <?= count($subjects) ?> of <?= $totalSubjects ?> subjects.
    </p>

    <?php if (count($subjects) > 0): ?>

        <div class="subjects">

            <?php foreach ($subjects as $subject): ?>

                <article class="subject-card">

                    <h2>
                        <?= htmlspecialchars($subject["subject_name"]) ?>
                    </h2>

                    <span class="semester">
                        Semester <?= (int) $subject["semester"] ?>
                    </span>

                    <div class="details">

                        <?php if (!empty($subject["subject_code"])): ?>
                            <p>
                                <strong>Code:</strong>
                                <?= htmlspecialchars($subject["subject_code"]) ?>
                            </p>
                        <?php endif; ?>

                        <p>
                            <strong>Credits:</strong>
                            <?= (int) $subject["credits"] ?>
                        </p>

                        <?php if (!empty($subject["instructor"])): ?>
                            <p>
                                <strong>Instructor:</strong>
                                <?= htmlspecialchars($subject["instructor"]) ?>
                            </p>
                        <?php endif; ?>

                        <?php if (!empty($subject["assessment_type"])): ?>
                            <p>
                                <strong>Assessment:</strong>
                                <?= htmlspecialchars($subject["assessment_type"]) ?>
                            </p>
                        <?php endif; ?>

                    </div>

                    <?php if (!empty($subject["description"])): ?>
                        <p class="description">
                            <?= htmlspecialchars($subject["description"]) ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($subject["owner_student_id"] !== null): ?>
                        <span class="personal-label">
                            Personal Subject
                        </span>
                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty">

            <?php if ($search !== "" || $semesterFilter !== ""): ?>

                No subjects found matching your search or filter.

                <br><br>

                Try changing your search or click Reset.

            <?php else: ?>

                You haven't added any subjects yet.

                <br><br>

                Click the "Add Subjects" button to choose courses
                from the catalog or create your own subject.

            <?php endif; ?>

        </div>

    <?php endif; ?>

</main>

</body>
</html>
