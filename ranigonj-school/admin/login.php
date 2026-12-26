<?php
session_start();

require_once "../config/database.php";

$error = "";

// Already logged in
if (isset($_SESSION["user_id"], $_SESSION["role"])) {

    if ($_SESSION["role"] === "teacher") {
        header("Location: teacher_dashboard.php");
        exit;
    }

    header("Location: dashboard.php");
    exit;
}


// Login submit
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($username === "" || $password === "") {

        $error = "Username and password are required.";

    } else {

        try {

            $stmt = $pdo->prepare("
                SELECT id, name, username, email, password, role, status
                FROM users
                WHERE username = ?
                LIMIT 1
            ");

            $stmt->execute([$username]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && $user["status"] === "active" &&
                password_verify($password, $user["password"])) {

                // Regenerate session ID for security
                session_regenerate_id(true);

                $_SESSION["user_id"] = $user["id"];
                $_SESSION["name"] = $user["name"];
                $_SESSION["username"] = $user["username"];
                $_SESSION["email"] = $user["email"];
                $_SESSION["role"] = $user["role"];

                // Teacher → Teacher Dashboard
                if ($user["role"] === "teacher") {

                    header("Location: teacher_dashboard.php");
                    exit;
                }

                // Admin / other authorized users → Admin Dashboard
                header("Location: dashboard.php");
                exit;

            } else {

                $error = "Invalid username or password.";
            }

        } catch (PDOException $e) {

            $error = "Something went wrong. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Login - Ranigonj High School</title>

    <style>

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(
                135deg,
                #0f766e,
                #064e3b
            );
            min-height: 100vh;

            display: flex;
            align-items: center;
            justify-content: center;

            padding: 20px;
        }

        .login-box {
            width: 100%;
            max-width: 420px;

            background: #ffffff;

            border-radius: 18px;

            padding: 35px 30px;

            box-shadow:
                0 20px 50px rgba(0,0,0,0.20);
        }

        .logo {
            text-align: center;
            margin-bottom: 15px;
        }

        .logo-icon {
            width: 70px;
            height: 70px;

            margin: auto;

            background: #0f766e;

            color: white;

            border-radius: 50%;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 32px;
        }

        h1 {
            text-align: center;

            color: #064e3b;

            font-size: 25px;

            margin-top: 15px;
        }

        .subtitle {
            text-align: center;

            color: #64748b;

            font-size: 14px;

            margin-top: 6px;

            margin-bottom: 25px;
        }

        .error {
            background: #fee2e2;

            color: #b91c1c;

            padding: 12px 14px;

            border-radius: 10px;

            margin-bottom: 18px;

            font-size: 14px;
        }

        label {
            display: block;

            font-weight: 600;

            color: #334155;

            margin-bottom: 7px;

            font-size: 14px;
        }

        .input-group {
            margin-bottom: 18px;
        }

        input {
            width: 100%;

            padding: 13px 14px;

            border: 1px solid #cbd5e1;

            border-radius: 10px;

            font-size: 15px;

            outline: none;

            transition: 0.2s;
        }

        input:focus {
            border-color: #0f766e;

            box-shadow:
                0 0 0 3px rgba(15,118,110,0.12);
        }

        button {
            width: 100%;

            padding: 14px;

            border: none;

            border-radius: 10px;

            background: #0f766e;

            color: white;

            font-size: 16px;

            font-weight: 700;

            cursor: pointer;

            transition: 0.2s;
        }

        button:hover {
            background: #115e59;
        }

        .forgot {
            text-align: center;

            margin-top: 18px;
        }

        .forgot a {
            color: #0f766e;

            text-decoration: none;

            font-size: 14px;

            font-weight: 600;
        }

        .forgot a:hover {
            text-decoration: underline;
        }

        .footer {
            text-align: center;

            margin-top: 25px;

            color: #94a3b8;

            font-size: 12px;
        }

    </style>

</head>

<body>

<div class="login-box">

    <div class="logo">
        <div class="logo-icon">
            🏫
        </div>
    </div>

    <h1>Ranigonj High School</h1>

    <div class="subtitle">
        Administration & Teacher Login
    </div>


    <?php if ($error !== ""): ?>

        <div class="error">
            ⚠️ <?= htmlspecialchars($error) ?>
        </div>

    <?php endif; ?>


    <form method="POST">

        <div class="input-group">

            <label for="username">
                Username
            </label>

            <input
                type="text"
                id="username"
                name="username"
                placeholder="Enter username"
                required
                autocomplete="username"
                value="<?= htmlspecialchars($_POST["username"] ?? "") ?>"
            >

        </div>


        <div class="input-group">

            <label for="password">
                Password
            </label>

            <input
                type="password"
                id="password"
                name="password"
                placeholder="Enter password"
                required
                autocomplete="current-password"
            >

        </div>


        <button type="submit">
            🔐 Login
        </button>

    </form>


    <div class="forgot">

        <a href="forgot_password.php">
            🔑 Forgot Password?
        </a>

    </div>


    <div class="footer">
        © <?= date("Y") ?> Ranigonj High School
    </div>

</div>

</body>
</html>