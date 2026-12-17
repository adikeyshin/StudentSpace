<?php
session_start();
require_once 'config/database.php';

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if ($name === "" || $email === "" || $password === "" || $confirm_password === "") {
        $error = "Please fill in all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $check->execute([$email]);

        if ($check->fetch()) {
            $error = "This email is already registered.";
        } else {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    "INSERT INTO users (name, email, password, role)
                     VALUES (?, ?, ?, 'student')"
                );
                $stmt->execute([$name, $email, $hashedPassword]);

                $userId = $pdo->lastInsertId();

                $studentStmt = $pdo->prepare(
                    "INSERT INTO students (user_id) VALUES (?)"
                );
                $studentStmt->execute([$userId]);

                $pdo->commit();

                $success = "Registration successful! You can now log in.";
            } catch (PDOException $e) {
                $pdo->rollBack();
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
        .success {
            background: #e8f8ed;
            color: #16743a;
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
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="message success">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">
        <label>Full Name</label>
        <input type="text" name="name" required>

        <label>Email Address</label>
        <input type="email" name="email" required>

        <label>Password</label>
        <input type="password" name="password" required minlength="8">

        <label>Confirm Password</label>
        <input type="password" name="confirm_password" required minlength="8">

        <button type="submit">Create Account</button>
    </form>

    <div class="auth-link">
        Already have an account?
        <a href="login.php">Login</a>
    </div>
</div>

</body>
</html>
