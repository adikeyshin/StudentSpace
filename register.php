<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/database.php';

$error = "";

if (empty($_SESSION["register_csrf_token"])) {
    $_SESSION["register_csrf_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST["name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";
    $csrfToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION["register_csrf_token"], $csrfToken)
    ) {
        $error = "Invalid request. Please refresh the page.";
    } elseif (
        $name === "" ||
        $email === "" ||
        $password === "" ||
        $confirmPassword === ""
    ) {
        $error = "Please fill in all fields.";
    } elseif (strlen($name) > 300) {
        $error = "Name is too long.";
    } elseif (strlen($email) > 254) {
        $error = "Email address is too long.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";
    } elseif (strlen($password) > 4096) {
        $error = "Password is too long.";
    } elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match.";
    } else {

        try {
            $check = $pdo->prepare(
                "SELECT id FROM users WHERE email = ? LIMIT 1"
            );
            $check->execute([$email]);

            if ($check->fetch()) {
                $error = "This email is already registered.";
            } else {

                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    "INSERT INTO users (name, email, password, role)
                     VALUES (?, ?, ?, 'student')"
                );

                $stmt->execute([
                    $name,
                    $email,
                    $hashedPassword
                ]);

                $userId = (int) $pdo->lastInsertId();

                $studentNumber = "SS-" .
                    strtoupper(bin2hex(random_bytes(5)));

                $studentStmt = $pdo->prepare(
                    "INSERT INTO students
                     (user_id, student_number, group_name)
                     VALUES (?, ?, ?)"
                );

                $studentStmt->execute([
                    $userId,
                    $studentNumber,
                    "Not assigned"
                ]);

                $pdo->commit();

                // Automatically log in the new user.
                session_regenerate_id(true);

                unset($_SESSION["register_csrf_token"]);

                $_SESSION["user_id"] = $userId;
                $_SESSION["user_name"] = $name;
                $_SESSION["user_email"] = $email;
                $_SESSION["user_role"] = "student";

                // Open the personal dashboard.
                header("Location: student/dashboard.php");
                exit;
            }

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($e->getCode() === "23000") {
                $error = "This email or student number is already registered. Please try again.";
            } else {
                $error = "Registration failed. Please try again.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Register | StudentSpace</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .auth-container {
            max-width: 460px;
            margin: 60px auto;
            padding: 35px;
            background: white;
            border-radius: 18px;
            box-shadow: 0 8px 35px rgba(0,0,0,0.07);
        }

        .auth-container h1 {
            margin-bottom: 10px;
        }

        .auth-container p {
            color: #777;
            margin-bottom: 25px;
        }

        .auth-container label {
            display: block;
            margin: 15px 0 7px;
            font-weight: 600;
        }

        .auth-container input {
            width: 100%;
            padding: 13px;
            border: 1px solid #ddd;
            border-radius: 9px;
            box-sizing: border-box;
        }

        .auth-container button {
            width: 100%;
            margin-top: 22px;
            padding: 14px;
            border: none;
            border-radius: 9px;
            background: #7657d5;
            color: white;
            font-size: 16px;
            cursor: pointer;
        }

        .message {
            padding: 12px;
            border-radius: 8px;
            margin: 15px 0;
        }

        .error {
            background: #ffe9e9;
            color: #b42318;
        }

        .auth-link {
            text-align: center;
            margin-top: 20px;
        }
    </style>
</head>

<body>

<div class="auth-container">

    <h1>Create Account</h1>
    <p>Join StudentSpace and manage your academic progress.</p>

    <?php if ($error): ?>
        <div class="message error">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["register_csrf_token"], ENT_QUOTES, 'UTF-8') ?>"
        >

        <label for="name">Full Name</label>
        <input
            type="text"
            id="name"
            name="name"
            required
            maxlength="100"
            autocomplete="name"
        >

        <label for="email">Email Address</label>
        <input
            type="email"
            id="email"
            name="email"
            required
            maxlength="254"
            autocomplete="email"
        >

        <label for="password">Password</label>
        <input
            type="password"
            id="password"
            name="password"
            required
            minlength="8"
            maxlength="4096"
            autocomplete="new-password"
        >

        <label for="confirm_password">Confirm Password</label>
        <input
            type="password"
            id="confirm_password"
            name="confirm_password"
            required
            minlength="8"
            maxlength="4096"
            autocomplete="new-password"
        >

        <button type="submit">Create Account</button>

    </form>

    <div class="auth-link">
        Already have an account?
        <a href="login.php">Login</a>
    </div>

</div>

</body>
</html>
