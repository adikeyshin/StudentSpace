<?php
require_once '../includes/auth.php';
require_once '../config/database.php';

$userId = (int) $_SESSION["user_id"];

// Find current student
$stmt = $pdo->prepare(
    "SELECT id FROM students WHERE user_id = ?"
);
$stmt->execute([$userId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student profile not found.");
}

$studentId = (int) $student["id"];

// CSRF protection
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

// Get student's enrolled subjects
$stmt = $pdo->prepare(
    "SELECT subjects.id, subjects.subject_name
     FROM student_subjects
     INNER JOIN subjects
        ON student_subjects.subject_id = subjects.id
     WHERE student_subjects.student_id = ?
     ORDER BY subjects.subject_name"
);
$stmt->execute([$studentId]);
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

$subjectIds = array_map(
    'intval',
    array_column($subjects, 'id')
);

// Handle form submissions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid request. Please refresh the page.");
    }

    $action = $_POST["action"] ?? "";

    // ADD GRADE
    if ($action === "add") {

        $subjectId = (int) ($_POST["subject_id"] ?? 0);
        $score = $_POST["score"] ?? "";
        $gradeDate = $_POST["grade_date"] ?? "";

        if (
            !in_array($subjectId, $subjectIds, true) ||
            !is_numeric($score) ||
            $score < 0 ||
            $score > 100 ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $gradeDate) ||
            !checkdate(
                (int) substr($gradeDate, 5, 2),
                (int) substr($gradeDate, 8, 2),
                (int) substr($gradeDate, 0, 4)
            ) ||
            $gradeDate > date('Y-m-d')
        ) {
            $error = "Please enter valid grade information.";
        } else {

            $stmt = $pdo->prepare(
                "INSERT INTO grades
                 (student_id, subject_id, score, grade_date)
                 VALUES (?, ?, ?, ?)"
            );

            $stmt->execute([
                $studentId,
                $subjectId,
                $score,
                $gradeDate
            ]);

            header("Location: grades.php?status=added");
            exit;
        }
    }

    // UPDATE GRADE
    elseif ($action === "update") {

        $gradeId = (int) ($_POST["grade_id"] ?? 0);
        $subjectId = (int) ($_POST["subject_id"] ?? 0);
        $score = $_POST["score"] ?? "";
        $gradeDate = $_POST["grade_date"] ?? "";

        if (
            !in_array($subjectId, $subjectIds, true) ||
            !is_numeric($score) ||
            $score < 0 ||
            $score > 100 ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $gradeDate) ||
            !checkdate(
                (int) substr($gradeDate, 5, 2),
                (int) substr($gradeDate, 8, 2),
                (int) substr($gradeDate, 0, 4)
            ) ||
            $gradeDate > date('Y-m-d')
        ) {
            $error = "Please enter valid grade information.";
        } else {

            $stmt = $pdo->prepare(
                "UPDATE grades
                 SET subject_id = ?, score = ?, grade_date = ?
                 WHERE id = ? AND student_id = ?"
            );

            $stmt->execute([
                $subjectId,
                $score,
                $gradeDate,
                $gradeId,
                $studentId
            ]);

            header("Location: grades.php?status=updated");
            exit;
        }
    }

    // DELETE GRADE
    elseif ($action === "delete") {

        $gradeId = (int) ($_POST["grade_id"] ?? 0);

        $stmt = $pdo->prepare(
            "DELETE FROM grades
             WHERE id = ? AND student_id = ?"
        );

        $stmt->execute([$gradeId, $studentId]);

        header("Location: grades.php?status=deleted");
        exit;
    }
}

// Status messages
if (isset($_GET["status"])) {
    $statuses = [
        "added" => "Grade added successfully!",
        "updated" => "Grade updated successfully!",
        "deleted" => "Grade deleted successfully!"
    ];

    $message = $statuses[$_GET["status"]] ?? "";
}

// Find grade for editing
$editGrade = null;

if (isset($_GET["edit"])) {

    $editId = (int) $_GET["edit"];

    $stmt = $pdo->prepare(
        "SELECT *
         FROM grades
         WHERE id = ? AND student_id = ?"
    );

    $stmt->execute([$editId, $studentId]);
    $editGrade = $stmt->fetch(PDO::FETCH_ASSOC);
}

// SEARCH AND FILTER PARAMETERS
$search = trim($_GET["search"] ?? "");
$dateFrom = $_GET["date_from"] ?? "";
$dateTo = $_GET["date_to"] ?? "";
$sort = $_GET["sort"] ?? "newest";

// Validate dates
if (
    $dateFrom !== "" &&
    (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) ||
     !checkdate(
         (int) substr($dateFrom, 5, 2),
         (int) substr($dateFrom, 8, 2),
         (int) substr($dateFrom, 0, 4)
     ))
) {
    $dateFrom = "";
}

if (
    $dateTo !== "" &&
    (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) ||
     !checkdate(
         (int) substr($dateTo, 5, 2),
         (int) substr($dateTo, 8, 2),
         (int) substr($dateTo, 0, 4)
     ))
) {
    $dateTo = "";
}

// Validate sorting option
$allowedSorts = [
    "newest" => "grades.grade_date DESC, grades.id DESC",
    "oldest" => "grades.grade_date ASC, grades.id ASC",
    "highest" => "grades.score DESC, grades.grade_date DESC",
    "lowest" => "grades.score ASC, grades.grade_date DESC"
];

if (!isset($allowedSorts[$sort])) {
    $sort = "newest";
}

// Build grade history query
$sql = "
    SELECT
        grades.id,
        grades.score,
        grades.grade_date,
        subjects.subject_name
    FROM grades
    INNER JOIN subjects
        ON grades.subject_id = subjects.id
    INNER JOIN student_subjects
        ON student_subjects.subject_id = subjects.id
    WHERE grades.student_id = ?
      AND student_subjects.student_id = ?
";

$params = [$studentId, $studentId];

// Search by subject name
if ($search !== "") {
    $sql .= " AND subjects.subject_name LIKE ?";
    $params[] = "%" . $search . "%";
}

// Filter from date
if ($dateFrom !== "") {
    $sql .= " AND grades.grade_date >= ?";
    $params[] = $dateFrom;
}

// Filter to date
if ($dateTo !== "") {
    $sql .= " AND grades.grade_date <= ?";
    $params[] = $dateTo;
}

$sql .= " ORDER BY " . $allowedSorts[$sort];

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$grades = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate overall average (independent of filters)
$stmt = $pdo->prepare(
    "SELECT AVG(score)
     FROM grades
     WHERE student_id = ?"
);

$stmt->execute([$studentId]);
$average = $stmt->fetchColumn();

$average = $average !== null
    ? round((float) $average, 1)
    : 0;

// Count all grades
$stmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM grades
     WHERE student_id = ?"
);
$stmt->execute([$studentId]);
$totalGrades = (int) $stmt->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Grades | StudentSpace</title>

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

        .back {
            color: #7657d5;
            text-decoration: none;
            font-weight: bold;
        }

        main {
            max-width: 1100px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .heading {
            margin-bottom: 25px;
        }

        .heading p {
            color: #777;
            margin-top: 8px;
        }

        .summary {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .summary-card {
            background: white;
            padding: 22px;
            border-radius: 15px;
            flex: 1;
            min-width: 180px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.04);
        }

        .summary-card span {
            color: #777;
        }

        .summary-card h2 {
            color: #7657d5;
            font-size: 30px;
            margin-top: 8px;
            margin-bottom: 0;
        }

        .form-section,
        .grades-section,
        .filter-section {
            background: white;
            padding: 25px;
            border-radius: 16px;
            margin-bottom: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.04);
        }

        h2 {
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            font-size: 14px;
        }

        input, select {
            width: 100%;
            padding: 13px;
            border: 1px solid #ddd;
            border-radius: 9px;
            font-size: 15px;
        }

        input:focus, select:focus {
            outline: none;
            border-color: #7657d5;
        }

        button, .cancel {
            display: inline-block;
            border: none;
            padding: 13px 20px;
            border-radius: 9px;
            cursor: pointer;
            font-weight: bold;
            font-size: 14px;
            text-decoration: none;
        }

        .submit, .search-button {
            background: #7657d5;
            color: white;
        }

        .submit:hover, .search-button:hover {
            background: #6243bd;
        }

        .cancel {
            background: #eee;
            color: #444;
            margin-left: 8px;
        }

        .message {
            background: #e8f7ed;
            color: #26834b;
            padding: 14px;
            border-radius: 9px;
            margin-bottom: 20px;
        }

        .error {
            background: #ffeaea;
            color: #b42318;
            padding: 14px;
            border-radius: 9px;
            margin-bottom: 20px;
        }

        .filter-form {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr auto auto;
            gap: 12px;
            align-items: end;
        }

        .filter-form .form-group {
            margin-bottom: 0;
        }

        .reset-button {
            display: inline-block;
            background: #eeeaf8;
            color: #7657d5;
            padding: 13px 18px;
            border-radius: 9px;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
            text-align: center;
        }

        .results-info {
            color: #777;
            font-size: 14px;
            margin-bottom: 18px;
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

        .actions {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap;
        }

        .edit {
            background: #f0ebff;
            color: #7657d5;
            text-decoration: none;
            padding: 8px 12px;
            border-radius: 7px;
            font-size: 13px;
        }

        .delete {
            background: #ffeaea;
            color: #c0392b;
            padding: 8px 12px;
            font-size: 13px;
        }

        .empty {
            color: #888;
            line-height: 1.6;
        }

        @media (max-width: 900px) {
            .filter-form {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 650px) {
            .table-wrapper {
                overflow-x: auto;
            }

            table {
                min-width: 600px;
            }

            .filter-form {
                grid-template-columns: 1fr;
            }

            header {
                padding: 18px 5%;
            }
        }
    </style>
</head>

<body>

<header>
    <div class="logo">StudentSpace</div>
    <a class="back" href="dashboard.php">← Back to Dashboard</a>
</header>

<main>

    <section class="heading">
        <h1>My Grades</h1>
        <p>Manage your academic performance and results.</p>
    </section>

    <?php if ($message): ?>
        <div class="message">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <section class="summary">

        <div class="summary-card">
            <span>Average Score</span>
            <h2><?= $average ?>%</h2>
        </div>

        <div class="summary-card">
            <span>Total Grades</span>
            <h2><?= $totalGrades ?></h2>
        </div>

    </section>

    <section class="form-section">

        <h2>
            <?= $editGrade ? "Edit Grade" : "Add New Grade" ?>
        </h2>

        <?php if (count($subjects) > 0): ?>

            <form method="POST" action="grades.php">

                <input type="hidden" name="csrf_token"
                       value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

                <input type="hidden" name="action"
                       value="<?= $editGrade ? "update" : "add" ?>">

                <?php if ($editGrade): ?>
                    <input type="hidden" name="grade_id"
                           value="<?= (int) $editGrade["id"] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="subject_id">Subject *</label>

                    <select name="subject_id" id="subject_id" required>
                        <option value="">Select subject</option>

                        <?php foreach ($subjects as $subject): ?>
                            <option
                                value="<?= (int) $subject["id"] ?>"
                                <?= $editGrade &&
                                    (int) $editGrade["subject_id"] === (int) $subject["id"]
                                    ? "selected" : "" ?>
                            >
                                <?= htmlspecialchars($subject["subject_name"]) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label for="score">Score (0–100) *</label>

                    <input
                        type="number"
                        id="score"
                        name="score"
                        min="0"
                        max="100"
                        step="0.01"
                        placeholder="Enter your score"
                        value="<?= $editGrade
                            ? htmlspecialchars((string) $editGrade["score"])
                            : "" ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="grade_date">Grade Date *</label>

                    <input
                        type="date"
                        id="grade_date"
                        name="grade_date"
                        max="<?= date('Y-m-d') ?>"
                        value="<?= $editGrade
                            ? htmlspecialchars($editGrade["grade_date"])
                            : date('Y-m-d') ?>"
                        required
                    >
                </div>

                <button type="submit" class="submit">
                    <?= $editGrade ? "Update Grade" : "Add Grade" ?>
                </button>

                <?php if ($editGrade): ?>
                    <a href="grades.php" class="cancel">Cancel</a>
                <?php endif; ?>

            </form>

        <?php else: ?>

            <p class="empty">
                You have no subjects yet.
                <a href="add_subject.php">Add subjects first</a>.
            </p>

        <?php endif; ?>

    </section>

    <!-- SEARCH AND FILTER -->
    <section class="filter-section">

        <h2>Search and Filter Grades</h2>

        <form method="GET" action="grades.php" class="filter-form">

            <div class="form-group">
                <label for="search">Subject</label>
                <input
                    type="text"
                    id="search"
                    name="search"
                    placeholder="Search subject..."
                    value="<?= htmlspecialchars($search) ?>"
                >
            </div>

            <div class="form-group">
                <label for="date_from">From Date</label>
                <input
                    type="date"
                    id="date_from"
                    name="date_from"
                    value="<?= htmlspecialchars($dateFrom) ?>"
                >
            </div>

            <div class="form-group">
                <label for="date_to">To Date</label>
                <input
                    type="date"
                    id="date_to"
                    name="date_to"
                    value="<?= htmlspecialchars($dateTo) ?>"
                >
            </div>

            <div class="form-group">
                <label for="sort">Sort By</label>
                <select name="sort" id="sort">
                    <option value="newest" <?= $sort === "newest" ? "selected" : "" ?>>
                        Newest
                    </option>
                    <option value="oldest" <?= $sort === "oldest" ? "selected" : "" ?>>
                        Oldest
                    </option>
                    <option value="highest" <?= $sort === "highest" ? "selected" : "" ?>>
                        Highest Score
                    </option>
                    <option value="lowest" <?= $sort === "lowest" ? "selected" : "" ?>>
                        Lowest Score
                    </option>
                </select>
            </div>

            <button type="submit" class="search-button">
                Search
            </button>

            <a href="grades.php" class="reset-button">
                Reset
            </a>

        </form>

    </section>

    <section class="grades-section">

        <h2>My Grade History</h2>

        <p class="results-info">
            Showing <?= count($grades) ?> of <?= $totalGrades ?> grades.
        </p>

        <?php if (count($grades) > 0): ?>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Score</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($grades as $grade): ?>

                            <tr>
                                <td>
                                    <?= htmlspecialchars($grade["subject_name"]) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars((string) $grade["score"]) ?>%
                                </td>

                                <td>
                                    <?= htmlspecialchars($grade["grade_date"]) ?>
                                </td>

                                <td>
                                    <div class="actions">

                                        <a class="edit"
                                           href="grades.php?edit=<?= (int) $grade["id"] ?>">
                                            Edit
                                        </a>

                                        <form method="POST"
                                              action="grades.php"
                                              onsubmit="return confirm('Are you sure you want to delete this grade?');">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

                                            <input type="hidden" name="action"
                                                   value="delete">

                                            <input type="hidden" name="grade_id"
                                                   value="<?= (int) $grade["id"] ?>">

                                            <button type="submit" class="delete">
                                                Delete
                                            </button>

                                        </form>

                                    </div>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>
                </table>
            </div>

        <?php else: ?>

            <p class="empty">
                No grades found. Try changing your search or filters.
            </p>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
