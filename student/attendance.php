<?php
require_once '../includes/auth.php';
require_once '../config/database.php';

$userId = (int) $_SESSION["user_id"];

// Find the currently logged-in student's profile.
$stmt = $pdo->prepare(
    "SELECT id FROM students WHERE user_id = ? LIMIT 1"
);
$stmt->execute([$userId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    http_response_code(403);
    exit("Student profile not found.");
}

$studentId = (int) $student["id"];

// CSRF protection.
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";
$filterError = "";

$allowedStatuses = ["present", "absent", "late"];
$allowedActions = ["add", "update", "delete"];

// Escape output safely.
function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Validate a real calendar date.
function isValidCalendarDate($date) {
    if (!is_string($date) ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    return checkdate(
        (int) substr($date, 5, 2),
        (int) substr($date, 8, 2),
        (int) substr($date, 0, 4)
    );
}

// Attendance entries cannot be dated in the future.
function isValidAttendanceDate($date) {
    return isValidCalendarDate($date)
        && $date <= date('Y-m-d');
}

// Get only subjects enrolled by this student.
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

// Handle submitted forms.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrfToken = $_POST["csrf_token"] ?? null;

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION["csrf_token"], $csrfToken)
    ) {
        http_response_code(403);
        exit("Invalid request. Please refresh the page.");
    }

    $action = $_POST["action"] ?? "";

    if (!is_string($action) ||
        !in_array($action, $allowedActions, true)) {

        $error = "Invalid action. Please try again.";

    } elseif ($action === "add") {

        $subjectId = filter_var(
            $_POST["subject_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $attendanceDate = $_POST["attendance_date"] ?? "";
        $status = $_POST["status"] ?? "";

        if (
            $subjectId === false ||
            !in_array($subjectId, $subjectIds, true) ||
            !isValidAttendanceDate($attendanceDate) ||
            !is_string($status) ||
            !in_array($status, $allowedStatuses, true)
        ) {
            $error = "Please enter valid attendance information.";

        } else {

            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO attendance
                     (student_id, subject_id, attendance_date, status)
                     VALUES (?, ?, ?, ?)"
                );

                $stmt->execute([
                    $studentId,
                    $subjectId,
                    $attendanceDate,
                    $status
                ]);

                header("Location: attendance.php?status=added");
                exit;

            } catch (PDOException $e) {

                if ($e->getCode() === "23000") {
                    $error = "Attendance for this subject and date already exists.";
                } else {
                    $error = "Could not save attendance. Please try again.";
                }
            }
        }

    } elseif ($action === "update") {

        $recordId = filter_var(
            $_POST["record_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $subjectId = filter_var(
            $_POST["subject_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $attendanceDate = $_POST["attendance_date"] ?? "";
        $status = $_POST["status"] ?? "";

        if (
            $recordId === false ||
            $recordId <= 0 ||
            $subjectId === false ||
            !in_array($subjectId, $subjectIds, true) ||
            !isValidAttendanceDate($attendanceDate) ||
            !is_string($status) ||
            !in_array($status, $allowedStatuses, true)
        ) {
            $error = "Please enter valid attendance information.";

        } else {

            // Confirm that the record belongs to this student.
            $check = $pdo->prepare(
                "SELECT id
                 FROM attendance
                 WHERE id = ? AND student_id = ?
                 LIMIT 1"
            );

            $check->execute([$recordId, $studentId]);

            if (!$check->fetch()) {
                http_response_code(404);
                $error = "Attendance record not found.";
            } else {

                try {
                    $stmt = $pdo->prepare(
                        "UPDATE attendance
                         SET subject_id = ?,
                             attendance_date = ?,
                             status = ?
                         WHERE id = ? AND student_id = ?"
                    );

                    $stmt->execute([
                        $subjectId,
                        $attendanceDate,
                        $status,
                        $recordId,
                        $studentId
                    ]);

                    header("Location: attendance.php?status=updated");
                    exit;

                } catch (PDOException $e) {

                    if ($e->getCode() === "23000") {
                        $error = "Attendance for this subject and date already exists.";
                    } else {
                        $error = "Could not update attendance. Please try again.";
                    }
                }
            }
        }

    } elseif ($action === "delete") {

        $recordId = filter_var(
            $_POST["record_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($recordId === false || $recordId <= 0) {
            $error = "Invalid attendance record.";

        } else {

            $stmt = $pdo->prepare(
                "DELETE FROM attendance
                 WHERE id = ? AND student_id = ?"
            );

            $stmt->execute([$recordId, $studentId]);

            if ($stmt->rowCount() > 0) {
                header("Location: attendance.php?status=deleted");
                exit;
            } else {
                http_response_code(404);
                $error = "Attendance record not found.";
            }
        }
    }
}

// Success messages.
if (isset($_GET["status"]) && is_string($_GET["status"])) {

    $statuses = [
        "added" => "Attendance record added successfully!",
        "updated" => "Attendance record updated successfully!",
        "deleted" => "Attendance record deleted successfully!"
    ];

    $message = $statuses[$_GET["status"]] ?? "";
}

// Find an attendance record for editing.
// The ownership condition prevents editing another student's record.
$editRecord = null;

if (isset($_GET["edit"])) {

    $editId = filter_var($_GET["edit"], FILTER_VALIDATE_INT);

    if ($editId !== false && $editId > 0) {

        $stmt = $pdo->prepare(
            "SELECT *
             FROM attendance
             WHERE id = ? AND student_id = ?
             LIMIT 1"
        );

        $stmt->execute([$editId, $studentId]);
        $editRecord = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$editRecord) {
        $error = "Attendance record not found or access denied.";
    }
}

// Read and validate filters.
$search = $_GET["search"] ?? "";
$statusFilter = $_GET["status_filter"] ?? "";
$dateFrom = $_GET["date_from"] ?? "";
$dateTo = $_GET["date_to"] ?? "";
$sort = $_GET["sort"] ?? "newest";

if (!is_string($search)) {
    $search = "";
}

$search = trim($search);

if (strlen($search) > 100) {
    $search = substr($search, 0, 100);
}

if (!is_string($statusFilter) ||
    !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = "";
}

if (!is_string($sort) ||
    !in_array($sort, ["newest", "oldest"], true)) {
    $sort = "newest";
}

// Validate filter dates.
// Future dates are allowed as filters, but not as attendance entries.
if ($dateFrom !== "" &&
    !isValidCalendarDate($dateFrom)) {
    $dateFrom = "";
    $filterError = "Invalid start date. Please select a valid date.";
}

if ($dateTo !== "" &&
    !isValidCalendarDate($dateTo)) {
    $dateTo = "";
    $filterError = "Invalid end date. Please select a valid date.";
}

if (
    $dateFrom !== "" &&
    $dateTo !== "" &&
    $dateFrom > $dateTo
) {
    $dateFrom = "";
    $dateTo = "";
    $filterError = "Start date cannot be later than end date.";
}

// Sorting whitelist.
$sortOptions = [
    "newest" => "attendance.attendance_date DESC, attendance.id DESC",
    "oldest" => "attendance.attendance_date ASC, attendance.id ASC"
];

$orderBy = $sortOptions[$sort];

// Build the student's attendance history query.
$sql = "
    SELECT
        attendance.id,
        attendance.subject_id,
        attendance.attendance_date,
        attendance.status,
        subjects.subject_name
    FROM attendance
    INNER JOIN subjects
        ON attendance.subject_id = subjects.id
    INNER JOIN student_subjects
        ON student_subjects.subject_id = subjects.id
    WHERE attendance.student_id = ?
      AND student_subjects.student_id = ?
";

$params = [$studentId, $studentId];

if ($search !== "") {
    $sql .= " AND subjects.subject_name LIKE ?";
    $params[] = "%" . $search . "%";
}

if ($statusFilter !== "") {
    $sql .= " AND attendance.status = ?";
    $params[] = $statusFilter;
}

if ($dateFrom !== "") {
    $sql .= " AND attendance.attendance_date >= ?";
    $params[] = $dateFrom;
}

if ($dateTo !== "") {
    $sql .= " AND attendance.attendance_date <= ?";
    $params[] = $dateTo;
}

$sql .= " ORDER BY " . $orderBy;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics for this student only.
// Statistics are independent of the selected filters.
$stmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present_count,
        SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS absent_count,
        SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS late_count
     FROM attendance
     WHERE student_id = ?"
);

$stmt->execute([$studentId]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$total = (int) $stats["total"];
$present = (int) $stats["present_count"];
$absent = (int) $stats["absent_count"];
$late = (int) $stats["late_count"];

$attendanceRate = $total > 0
    ? round(($present / $total) * 100)
    : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Attendance | StudentSpace</title>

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

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat,
        .form-section,
        .history {
            background: white;
            padding: 23px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.04);
        }

        .stat p {
            color: #777;
            margin-bottom: 12px;
        }

        .stat h2 {
            color: #7657d5;
            font-size: 27px;
        }

        .form-section,
        .history {
            margin-bottom: 25px;
        }

        .form-section h2,
        .history h2 {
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
            background: white;
        }

        button, .cancel, .reset {
            display: inline-block;
            border: none;
            padding: 12px 18px;
            border-radius: 9px;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            font-size: 13px;
        }

        .submit {
            background: #7657d5;
            color: white;
        }

        .cancel, .reset {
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

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 15px;
        }

        .filter-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .filter-button {
            background: #7657d5;
            color: white;
        }

        .filter-info {
            color: #777;
            font-size: 14px;
            margin-bottom: 15px;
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
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .present {
            background: #e8f7ed;
            color: #26834b;
        }

        .absent {
            background: #ffeaea;
            color: #c0392b;
        }

        .late {
            background: #fff4dc;
            color: #a66a00;
        }

        .empty {
            color: #888;
            line-height: 1.6;
        }

        @media (max-width: 800px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .filter-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {
            header {
                padding: 18px 5%;
            }

            main {
                margin: 25px auto;
            }

            .stats, .filter-grid {
                grid-template-columns: 1fr;
            }

            .table-wrapper {
                overflow-x: auto;
            }

            table {
                min-width: 650px;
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
        <h1>My Attendance</h1>
        <p>Track and manage your class attendance.</p>
    </section>

    <?php if ($message): ?>
        <div class="message"><?= e($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($filterError): ?>
        <div class="error"><?= e($filterError) ?></div>
    <?php endif; ?>

    <section class="stats">

        <div class="stat">
            <p>Attendance Rate</p>
            <h2><?= $attendanceRate ?>%</h2>
        </div>

        <div class="stat">
            <p>Present</p>
            <h2><?= $present ?></h2>
        </div>

        <div class="stat">
            <p>Absent</p>
            <h2><?= $absent ?></h2>
        </div>

        <div class="stat">
            <p>Late</p>
            <h2><?= $late ?></h2>
        </div>

    </section>

    <section class="form-section">

        <h2>
            <?= $editRecord ? "Edit Attendance" : "Add Attendance" ?>
        </h2>

        <?php if (count($subjects) > 0): ?>

            <form method="POST" action="attendance.php">

                <input type="hidden" name="csrf_token"
                       value="<?= e($_SESSION["csrf_token"]) ?>">

                <input type="hidden" name="action"
                       value="<?= $editRecord ? "update" : "add" ?>">

                <?php if ($editRecord): ?>
                    <input type="hidden" name="record_id"
                           value="<?= (int) $editRecord["id"] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="subject_id">Subject *</label>

                    <select name="subject_id" id="subject_id" required>
                        <option value="">Select subject</option>

                        <?php foreach ($subjects as $subject): ?>
                            <option
                                value="<?= (int) $subject["id"] ?>"
                                <?= $editRecord &&
                                    (int) $editRecord["subject_id"] === (int) $subject["id"]
                                    ? "selected" : "" ?>
                            >
                                <?= e($subject["subject_name"]) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label for="attendance_date">Date *</label>

                    <input
                        type="date"
                        id="attendance_date"
                        name="attendance_date"
                        max="<?= e(date('Y-m-d')) ?>"
                        value="<?= $editRecord
                            ? e($editRecord["attendance_date"])
                            : e(date('Y-m-d')) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="status">Status *</label>

                    <select name="status" id="status" required>
                        <option value="">Select status</option>

                        <option value="present"
                            <?= $editRecord && $editRecord["status"] === "present"
                                ? "selected" : "" ?>>
                            Present
                        </option>

                        <option value="absent"
                            <?= $editRecord && $editRecord["status"] === "absent"
                                ? "selected" : "" ?>>
                            Absent
                        </option>

                        <option value="late"
                            <?= $editRecord && $editRecord["status"] === "late"
                                ? "selected" : "" ?>>
                            Late
                        </option>
                    </select>
                </div>

                <button type="submit" class="submit">
                    <?= $editRecord ? "Update Attendance" : "Add Attendance" ?>
                </button>

                <?php if ($editRecord): ?>
                    <a href="attendance.php" class="cancel">Cancel</a>
                <?php endif; ?>

            </form>

        <?php else: ?>

            <p class="empty">
                You have no subjects yet.
                <a href="add_subject.php">Add subjects first</a>.
            </p>

        <?php endif; ?>

    </section>

    <section class="history">

        <h2>Search and Filter Attendance</h2>

        <form method="GET" action="attendance.php">

            <div class="filter-grid">

                <div class="form-group">
                    <label for="search">Search by subject</label>
                    <input
                        type="text"
                        id="search"
                        name="search"
                        maxlength="100"
                        placeholder="Enter subject name..."
                        value="<?= e($search) ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="status_filter">Filter by status</label>
                    <select name="status_filter" id="status_filter">
                        <option value="">All statuses</option>
                        <option value="present" <?= $statusFilter === "present" ? "selected" : "" ?>>
                            Present
                        </option>
                        <option value="absent" <?= $statusFilter === "absent" ? "selected" : "" ?>>
                            Absent
                        </option>
                        <option value="late" <?= $statusFilter === "late" ? "selected" : "" ?>>
                            Late
                        </option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="sort">Sort by date</label>
                    <select name="sort" id="sort">
                        <option value="newest" <?= $sort === "newest" ? "selected" : "" ?>>
                            Newest first
                        </option>
                        <option value="oldest" <?= $sort === "oldest" ? "selected" : "" ?>>
                            Oldest first
                        </option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="date_from">From date</label>
                    <input
                        type="date"
                        id="date_from"
                        name="date_from"
                        value="<?= e($dateFrom) ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="date_to">To date</label>
                    <input
                        type="date"
                        id="date_to"
                        name="date_to"
                        value="<?= e($dateTo) ?>"
                    >
                </div>

            </div>

            <div class="filter-actions">
                <button type="submit" class="filter-button">
                    Apply Filters
                </button>

                <a href="attendance.php" class="reset">
                    Reset
                </a>
            </div>

        </form>

    </section>

    <section class="history">

        <h2>Attendance History</h2>

        <p class="filter-info">
            Showing <?= count($records) ?> record(s).
            Total records: <?= $total ?>.
        </p>

        <?php if (count($records) > 0): ?>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($records as $record): ?>

                            <tr>
                                <td><?= e($record["subject_name"]) ?></td>

                                <td><?= e($record["attendance_date"]) ?></td>

                                <td>
                                    <span class="status <?= e($record["status"]) ?>">
                                        <?= e($record["status"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="actions">

                                        <a class="edit"
                                           href="attendance.php?edit=<?= (int) $record["id"] ?>">
                                            Edit
                                        </a>

                                        <form method="POST"
                                              action="attendance.php"
                                              onsubmit="return confirm('Delete this attendance record?');">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?= e($_SESSION["csrf_token"]) ?>">

                                            <input type="hidden" name="action"
                                                   value="delete">

                                            <input type="hidden" name="record_id"
                                                   value="<?= (int) $record["id"] ?>">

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
                No attendance records match your search.
                Try changing the filters or click Reset.
            </p>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
