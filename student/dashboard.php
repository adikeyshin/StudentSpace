<?php
require_once '../includes/auth.php';
require_once '../config/database.php';

$userId = $_SESSION["user_id"];
$userName = $_SESSION["user_name"];

// Find student profile
$stmt = $pdo->prepare(
    "SELECT id, student_number, group_name
     FROM students
     WHERE user_id = ?"
);
$stmt->execute([$userId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student profile not found.");
}

$studentId = (int) $student["id"];

// Count enrolled subjects and calculate total credits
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
$subjectStats = $stmt->fetch(PDO::FETCH_ASSOC);

$subjectCount = (int) $subjectStats["subject_count"];
$totalCredits = (int) $subjectStats["total_credits"];

// Calculate average score
$stmt = $pdo->prepare(
    "SELECT AVG(score)
     FROM grades
     WHERE student_id = ?"
);
$stmt->execute([$studentId]);
$averageScore = $stmt->fetchColumn();

$averageScore = $averageScore !== null
    ? round((float) $averageScore, 1)
    : 0;

// Calculate attendance
$stmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS attended
     FROM attendance
     WHERE student_id = ?"
);
$stmt->execute([$studentId]);
$attendance = $stmt->fetch(PDO::FETCH_ASSOC);

$totalAttendance = (int) $attendance["total"];
$attended = (int) $attendance["attended"];

$attendanceRate = $totalAttendance > 0
    ? round(($attended / $totalAttendance) * 100)
    : 0;

// Get recent grades only from student's enrolled subjects
$stmt = $pdo->prepare(
    "SELECT
        subjects.subject_name,
        grades.score,
        grades.grade_date
     FROM grades
     INNER JOIN subjects
        ON grades.subject_id = subjects.id
     INNER JOIN student_subjects
        ON student_subjects.subject_id = subjects.id
     WHERE grades.student_id = ?
       AND student_subjects.student_id = ?
     ORDER BY grades.grade_date DESC, grades.id DESC
     LIMIT 5"
);
$stmt->execute([$studentId, $studentId]);
$recentGrades = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Display group
$groupName = trim($student["group_name"] ?? "");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | StudentSpace</title>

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

        .navbar {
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

        .navbar a {
            text-decoration: none;
            color: #7657d5;
            font-weight: bold;
        }

        .container {
            max-width: 1100px;
            margin: 45px auto;
            padding: 0 20px;
        }

        .welcome {
            margin-bottom: 30px;
        }

        .welcome h1 {
            font-size: 30px;
            margin-bottom: 10px;
        }

        .welcome p {
            color: #777;
        }

        .profile {
            margin-top: 10px;
            font-size: 14px;
            color: #7657d5;
        }

        .cards {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }

        .card {
            background: white;
            padding: 25px;
            border-radius: 16px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.04);
        }

        .card p {
            color: #777;
            margin-bottom: 15px;
        }

        .card h2 {
            color: #7657d5;
            font-size: 30px;
        }

        .quick-links {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 35px;
        }

        .quick-links a {
            background: #7657d5;
            color: white;
            text-decoration: none;
            padding: 12px 18px;
            border-radius: 10px;
            font-weight: bold;
            font-size: 14px;
            transition: background 0.2s;
        }

        .quick-links a:hover {
            background: #6243bd;
        }

        .section {
            background: white;
            padding: 25px;
            border-radius: 16px;
        }

        .section h2 {
            margin-bottom: 20px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        th {
            color: #777;
            font-size: 13px;
        }

        .empty {
            color: #888;
            padding: 20px 0;
        }

        @media (max-width: 900px) {
            .cards {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 550px) {
            .cards {
                grid-template-columns: 1fr;
            }

            .welcome h1 {
                font-size: 24px;
            }

            .section {
                overflow-x: auto;
            }

            .navbar {
                padding: 18px 5%;
            }
        }
    </style>
</head>

<body>

<header class="navbar">
    <div class="logo">StudentSpace</div>
    <a href="../logout.php">Logout</a>
</header>

<main class="container">

    <section class="welcome">
        <h1>
            Welcome back, <?= htmlspecialchars($userName) ?>!
        </h1>

        <p>Here is your academic overview.</p>

        <div class="profile">
            Group: <?= htmlspecialchars(
                $groupName !== "" ? $groupName : "Not assigned"
            ) ?>
        </div>
    </section>

    <section class="cards">

        <div class="card">
            <p>Average Score</p>
            <h2><?= $averageScore ?>%</h2>
        </div>

        <div class="card">
            <p>My Subjects</p>
            <h2><?= $subjectCount ?></h2>
        </div>

        <div class="card">
            <p>Total Credits</p>
            <h2><?= $totalCredits ?></h2>
        </div>

        <div class="card">
            <p>Attendance</p>
            <h2><?= $attendanceRate ?>%</h2>
        </div>

    </section>

    <nav class="quick-links">
        <a href="subjects.php">My Subjects</a>
        <a href="add_subject.php">Add Subjects</a>
        <a href="grades.php">My Grades</a>
        <a href="attendance.php">My Attendance</a>
    </nav>

    <section class="section">
        <h2>Recent Grades</h2>

        <?php if (count($recentGrades) > 0): ?>

            <table>
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>Score</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($recentGrades as $grade): ?>
                        <tr>
                            <td>
                                <?= htmlspecialchars($grade["subject_name"]) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($grade["score"]) ?>%
                            </td>

                            <td>
                                <?= htmlspecialchars($grade["grade_date"]) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

        <?php else: ?>

            <p class="empty">
                You don't have any grades yet.
            </p>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
