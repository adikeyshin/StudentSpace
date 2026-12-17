<?php
require_once "../includes/auth.php";
require_once "../config/database.php";

$userId = $_SESSION["user_id"];

$stmt = $pdo->prepare(
    "SELECT id FROM students WHERE user_id = ?"
);
$stmt->execute([$userId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student profile not found.");
}

$studentId = (int)$student["id"];

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

// Add an existing subject to the student's list
if ($_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["add_existing"])) {

    if (!hash_equals(
        $_SESSION["csrf_token"],
        $_POST["csrf_token"] ?? ""
    )) {
        $error = "Invalid request. Please refresh the page.";
    } else {
        $subjectId = (int)($_POST["subject_id"] ?? 0);

        $check = $pdo->prepare(
            "SELECT id FROM subjects
             WHERE id = ?
             AND (owner_student_id IS NULL OR owner_student_id = ?)"
        );
        $check->execute([$subjectId, $studentId]);

        if (!$check->fetch()) {
            $error = "Subject not found.";
        } else {
            $insert = $pdo->prepare(
                "INSERT IGNORE INTO student_subjects
                 (student_id, subject_id)
                 VALUES (?, ?)"
            );
            $insert->execute([$studentId, $subjectId]);

            $message = "Subject added to your list!";
        }
    }
}

// Create a personal subject
if ($_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["create_subject"])) {

    if (!hash_equals(
        $_SESSION["csrf_token"],
        $_POST["csrf_token"] ?? ""
    )) {
        $error = "Invalid request. Please refresh the page.";
    } else {
        $name = trim($_POST["subject_name"] ?? "");
        $semester = (int)($_POST["semester"] ?? 0);
        $credits = (int)($_POST["credits"] ?? 0);
        $instructor = trim($_POST["instructor"] ?? "");
        $assessment = trim($_POST["assessment_type"] ?? "");
        $code = trim($_POST["subject_code"] ?? "");
        $description = trim($_POST["description"] ?? "");

        if ($name === "" || $semester < 1 || $semester > 12
            || $credits < 1 || $credits > 30) {
            $error = "Please enter valid subject information.";
        } else {
            try {
                $pdo->beginTransaction();

                $insert = $pdo->prepare(
                    "INSERT INTO subjects
                    (owner_student_id, subject_name, semester,
                     description, subject_code, credits,
                     instructor, assessment_type)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                );

                $insert->execute([
                    $studentId,
                    $name,
                    $semester,
                    $description,
                    $code,
                    $credits,
                    $instructor,
                    $assessment
                ]);

                $newSubjectId = (int)$pdo->lastInsertId();

                $link = $pdo->prepare(
                    "INSERT INTO student_subjects
                    (student_id, subject_id)
                    VALUES (?, ?)"
                );

                $link->execute([$studentId, $newSubjectId]);

                $pdo->commit();

                $message = "Your personal subject was created successfully!";
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = "Could not create the subject. Please try again.";
            }
        }
    }
}

// Load available subjects
$stmt = $pdo->prepare(
    "SELECT s.*
     FROM subjects s
     WHERE s.owner_student_id IS NULL
        OR s.owner_student_id = ?
     ORDER BY s.semester, s.subject_name"
);
$stmt->execute([$studentId]);
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Load subjects already selected by this student
$stmt = $pdo->prepare(
    "SELECT subject_id FROM student_subjects
     WHERE student_id = ?"
);
$stmt->execute([$studentId]);

$selectedSubjects = $stmt->fetchAll(PDO::FETCH_COLUMN);
$selectedSubjects = array_map("intval", $selectedSubjects);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Subjects | StudentSpace</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 35px 20px;
            background: #f5f8f6;
            color: #26352d;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 950px;
            margin: auto;
        }

        h1 {
            margin-bottom: 8px;
        }

        .subtitle {
            color: #718078;
            margin-bottom: 30px;
        }

        .card {
            background: white;
            padding: 25px;
            border-radius: 16px;
            margin-bottom: 25px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.04);
        }

        h2 {
            margin-top: 0;
            font-size: 21px;
        }

        .subject {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            padding: 16px 0;
            border-bottom: 1px solid #edf1ee;
        }

        .subject:last-child {
            border-bottom: none;
        }

        .subject p {
            margin: 6px 0 0;
            color: #78847d;
            font-size: 14px;
        }

        input, select, textarea {
            width: 100%;
            padding: 12px;
            margin-top: 7px;
            margin-bottom: 15px;
            border: 1px solid #dce5df;
            border-radius: 9px;
            font-size: 14px;
        }

        label {
            font-size: 14px;
            font-weight: bold;
        }

        button {
            background: #268653;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 9px;
            cursor: pointer;
            font-weight: bold;
        }

        button:hover {
            background: #1d7044;
        }

        button:disabled {
            background: #aab8af;
            cursor: not-allowed;
        }

        .status {
            background: #e7f5eb;
            color: #236b3e;
            padding: 13px;
            border-radius: 9px;
            margin-bottom: 20px;
        }

        .error {
            background: #fdeaea;
            color: #a52b2b;
            padding: 13px;
            border-radius: 9px;
            margin-bottom: 20px;
        }

        .back {
            display: inline-block;
            margin-bottom: 20px;
            color: #268653;
            text-decoration: none;
        }

        .badge {
            color: #268653;
            font-size: 12px;
            font-weight: bold;
        }

        @media (max-width: 600px) {
            body {
                padding: 20px 12px;
            }

            .card {
                padding: 18px;
            }

            .subject {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
</head>

<body>
<div class="container">

    <a class="back" href="subjects.php">← Back to My Subjects</a>

    <h1>Add Subjects</h1>
    <p class="subtitle">
        Choose from the catalog or create your own subject.
    </p>

    <?php if ($message): ?>
        <div class="status">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <h2>Subject Catalog</h2>

        <?php if (count($subjects) > 0): ?>

            <?php foreach ($subjects as $subject): ?>
                <div class="subject">
                    <div>
                        <strong>
                            <?= htmlspecialchars($subject["subject_name"]) ?>
                        </strong>

                        <p>
                            Semester: <?= (int)$subject["semester"] ?>
                            · Credits: <?= (int)$subject["credits"] ?>
                        </p>

                        <?php if ($subject["owner_student_id"] !== null): ?>
                            <span class="badge">MY SUBJECT</span>
                        <?php else: ?>
                            <span class="badge">GENERAL CATALOG</span>
                        <?php endif; ?>
                    </div>

                    <?php if (in_array(
                        (int)$subject["id"],
                        $selectedSubjects,
                        true
                    )): ?>
                        <button disabled>Already added</button>
                    <?php else: ?>
                        <form method="POST">
                            <input type="hidden" name="csrf_token"
                                value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">
                            <input type="hidden" name="subject_id"
                                value="<?= (int)$subject["id"] ?>">
                            <button type="submit" name="add_existing">
                                Add subject
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

        <?php else: ?>
            <p>No subjects available.</p>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Create Your Own Subject</h2>

        <form method="POST">
            <input type="hidden" name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

            <label>Subject Name *</label>
            <input type="text" name="subject_name"
                maxlength="150" required>

            <label>Subject Code</label>
            <input type="text" name="subject_code"
                maxlength="30">

            <label>Semester *</label>
            <input type="number" name="semester"
                min="1" max="12" required>

            <label>Credits *</label>
            <input type="number" name="credits"
                min="1" max="30" required>

            <label>Instructor</label>
            <input type="text" name="instructor"
                maxlength="150">

            <label>Assessment Type</label>
            <select name="assessment_type">
                <option value="">Select assessment</option>
                <option value="Exam">Exam</option>
                <option value="Project">Project</option>
                <option value="Test">Test</option>
                <option value="Other">Other</option>
            </select>

            <label>Description</label>
            <textarea name="description" rows="3"></textarea>

            <button type="submit" name="create_subject">
                Create Personal Subject
            </button>
        </form>
    </div>

</div>
</body>
</html>
