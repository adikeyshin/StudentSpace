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

// Получаем только предметы, добавленные этим студентом
$stmt = $pdo->prepare(
    "SELECT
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
     ORDER BY subjects.semester, subjects.subject_name"
);

$stmt->execute([$studentId]);
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Считаем общее количество кредитов
$totalCredits = 0;

foreach ($subjects as $subject) {
    $totalCredits += (int) $subject["credits"];
}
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
            margin-bottom: 30px;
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
        }
    </style>
</head>

<body>

<header>
    <div class="logo">StudentSpace</div>
    <a href="dashboard.php">Dashboard</a>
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
            <strong><?= count($subjects) ?></strong>
            <span>My Subjects</span>
        </div>

        <div class="stat">
            <strong><?= $totalCredits ?></strong>
            <span>Total Credits</span>
        </div>
    </div>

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
            You haven't added any subjects yet.

            <br><br>

            Click the "Add Subjects" button to choose courses
            from the catalog or create your own subject.
        </div>

    <?php endif; ?>

</main>

</body>
</html>
