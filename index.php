<?php
$title = "StudentSpace";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?php echo $title; ?></title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

    <header class="navbar">

        <div class="logo">StudentSpace</div>

        <nav class="nav-links">
            <a href="index.php">Home</a>
            <a href="#features">Features</a>
            <a href="login.php">Login</a>
            <a href="register.php" class="btn">Get Started</a>
        </nav>

    </header>


    <section class="hero">

        <div class="hero-content">

            <h1>
                Manage Your Studies.
                <span>Achieve More.</span>
            </h1>

            <p>
                StudentSpace helps you track your academic
                performance, manage your grades and monitor
                your progress in one simple platform.
            </p>

            <a href="register.php" class="btn">
                Get Started →
            </a>

        </div>


        <div class="hero-card">

            <h3>Academic Overview</h3>

            <div class="stat">
                <h2>3.75</h2>
                <p>Current GPA</p>
            </div>

            <div class="stat">
                <h2>6</h2>
                <p>Active Subjects</p>
            </div>

            <div class="stat">
                <h2>95%</h2>
                <p>Attendance</p>
            </div>

        </div>

    </section>


    <section class="features" id="features">

        <h2>Everything You Need</h2>

        <div class="feature-list">

            <div class="feature">
                <h3>Academic Progress</h3>
                <p>
                    Track your grades and monitor
                    your academic performance.
                </p>
            </div>

            <div class="feature">
                <h3>GPA Calculator</h3>
                <p>
                    Calculate your average score
                    and follow your progress.
                </p>
            </div>

            <div class="feature">
                <h3>Attendance Tracking</h3>
                <p>
                    Keep track of your attendance
                    across all subjects.
                </p>
            </div>

        </div>

    </section>


    <footer>
        © 2026 StudentSpace. All rights reserved.
    </footer>

</body>
</html>
