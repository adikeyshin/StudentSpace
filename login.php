<?php
session_start();
require_once 'config/database.php';

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {
        $error = "Please fill in all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        $stmt = $pdo->prepare(
            "SELECT id, name, email, password, role
             FROM users
             WHERE email = ?"
        );

        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user["password"])) {
            session_regenerate_id(true);

            $_SESSION["user_id"] = $user["id"];
            $_SESSION["user_name"] = $user["name"];
            $_SESSION["user_email"] = $user["email"];
            $_SESSION["user_role"] = $user["role"];

            header("Location: index.php");
            exit;
        } else {
            $error = "Incorrect email or password.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | StudentSpace</title>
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

    <h1>Welcome Back</h1>
    <p>Log in to your StudentSpace account.</p>

    <?php if ($error): ?>
        <div class="message">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">

        <label>Email Address</label>
        <input
            type="email"
            name="email"
            required
            placeholder="Enter your email"
        >

        <label>Password</label>
        <input
            type="password"
            name="password"
            required
            placeholder="Enter your password"
        >

        <button type="submit">Login</button>

    </form>

    <div class="auth-link">
        Don't have an account?
        <a href="register.php">Create Account</a>
    </div>

</div>

</body>
</html>
