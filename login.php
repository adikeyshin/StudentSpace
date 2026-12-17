<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/database.php';

$error = "";

if (empty($_SESSION["login_csrf_token"])) {
    $_SESSION["login_csrf_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $csrfToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION["login_csrf_token"], $csrfToken)
    ) {
        $error = "Invalid request. Please refresh the page.";

    } elseif ($email === "" || $password === "") {
        $error = "Please fill in all fields.";

    } elseif (
        strlen($email) > 254 ||
        strlen($password) > 4096
    ) {
        $error = "The entered information is too long.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";

    } else {

        $stmt = $pdo->prepare(
            "SELECT id, name, email, password, role
             FROM users
             WHERE email = ?
             LIMIT 1"
        );

        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user["password"])) {

            session_regenerate_id(true);

            unset($_SESSION["login_csrf_token"]);

            $_SESSION["user_id"] = $user["id"];
            $_SESSION["user_name"] = $user["name"];
            $_SESSION["user_email"] = $user["email"];
            $_SESSION["user_role"] = $user["role"];

            // Open the personal student dashboard after login
            header("Location: student/dashboard.php");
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
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION["login_csrf_token"], ENT_QUOTES, 'UTF-8') ?>"
        >

        <label for="email">Email Address</label>
        <input
            type="email"
            id="email"
            name="email"
            required
            maxlength="254"
            placeholder="Enter your email"
            autocomplete="email"
        >

        <label for="password">Password</label>
        <input
            type="password"
            id="password"
            name="password"
            required
            maxlength="4096"
            placeholder="Enter your password"
            autocomplete="current-password"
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
