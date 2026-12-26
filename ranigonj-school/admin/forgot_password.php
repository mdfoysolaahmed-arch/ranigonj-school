<?php

session_start();
require_once "../config/database.php";


function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}


/*
|--------------------------------------------------------------------------
| Create Password Reset Table Automatically
|--------------------------------------------------------------------------
*/

try {

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS password_resets (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,

            PRIMARY KEY (id),

            INDEX idx_password_reset_user (user_id),
            INDEX idx_password_reset_token (token_hash),
            INDEX idx_password_reset_expiry (expires_at),

            CONSTRAINT fk_password_reset_user
                FOREIGN KEY (user_id)
                REFERENCES users(id)
                ON DELETE CASCADE
                ON UPDATE CASCADE
        )
        ENGINE=InnoDB
        DEFAULT CHARSET=utf8mb4
    ");

} catch (PDOException $e) {

    die("Password reset setup failed.");
}


$message = "";


/*
|--------------------------------------------------------------------------
| Handle Request
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $identity =
        trim($_POST["identity"] ?? "");


    /*
    |--------------------------------------------------------------------------
    | Always show same message
    | This prevents account enumeration.
    |--------------------------------------------------------------------------
    */

    $message =
        "যদি এই তথ্যের সাথে কোনো Teacher Account থাকে, "
        . "তাহলে password reset করার নির্দেশনা পাঠানো হবে।";


    if ($identity !== "") {

        /*
        |--------------------------------------------------------------------------
        | Find Teacher Account
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                u.id,
                u.name,
                u.email,
                u.username,
                u.status

            FROM users u

            WHERE u.role = 'teacher'

            AND (
                u.username = ?
                OR u.email = ?
            )

            LIMIT 1
        ");

        $stmt->execute([
            $identity,
            $identity
        ]);

        $user =
            $stmt->fetch(PDO::FETCH_ASSOC);


        if (
            $user &&
            $user["status"] === "active" &&
            !empty($user["email"])
        ) {

            /*
            |--------------------------------------------------------------------------
            | Delete old unused tokens
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                DELETE FROM password_resets
                WHERE user_id = ?
                AND (
                    used_at IS NOT NULL
                    OR expires_at < NOW()
                )
            ");

            $stmt->execute([
                $user["id"]
            ]);


            /*
            |--------------------------------------------------------------------------
            | Generate Secure Token
            |--------------------------------------------------------------------------
            */

            $rawToken =
                bin2hex(
                    random_bytes(32)
                );

            $tokenHash =
                hash(
                    "sha256",
                    $rawToken
                );


            /*
            |--------------------------------------------------------------------------
            | Expire after 30 minutes
            |--------------------------------------------------------------------------
            */

            $expiresAt =
                date(
                    "Y-m-d H:i:s",
                    time() + (30 * 60)
                );


            /*
            |--------------------------------------------------------------------------
            | Store Token
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                INSERT INTO password_resets
                (
                    user_id,
                    token_hash,
                    expires_at
                )
                VALUES
                (
                    ?,
                    ?,
                    ?
                )
            ");

            $stmt->execute([
                $user["id"],
                $tokenHash,
                $expiresAt
            ]);


            /*
            |--------------------------------------------------------------------------
            | Create Reset URL
            |--------------------------------------------------------------------------
            */

            $scheme =
                (!empty($_SERVER["HTTPS"])
                && $_SERVER["HTTPS"] !== "off")
                    ? "https"
                    : "http";

            $host =
                $_SERVER["HTTP_HOST"]
                ?? "localhost";

            $resetUrl =
                $scheme
                . "://"
                . $host
                . "/admin/reset_password.php?token="
                . urlencode($rawToken);


            /*
            |--------------------------------------------------------------------------
            | Email
            |--------------------------------------------------------------------------
            */

            $subject =
                "Ranigonj High School - Password Reset";


            $emailBody =
                "Assalamu Alaikum "
                . $user["name"]
                . ",\n\n"

                . "আপনার Ranigonj High School Teacher "
                . "Account-এর password reset করার জন্য "
                . "একটি request করা হয়েছে।\n\n"

                . "Password Reset Link:\n"
                . $resetUrl
                . "\n\n"

                . "এই link 30 মিনিটের জন্য valid থাকবে "
                . "এবং একবার ব্যবহার করা যাবে।\n\n"

                . "আপনি যদি এই request না করে থাকেন, "
                . "তাহলে এই email উপেক্ষা করুন।\n\n"

                . "Ranigonj High School";


            $headers =
                "From: Ranigonj High School <no-reply@ranigonj-school.local>\r\n"
                . "Reply-To: no-reply@ranigonj-school.local\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n";


            /*
            |--------------------------------------------------------------------------
            | Send Email
            |--------------------------------------------------------------------------
            */

            @mail(
                $user["email"],
                $subject,
                $emailBody,
                $headers
            );
        }
    }
}

?>

<!DOCTYPE html>

<html lang="bn">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    Forgot Password | Ranigonj High School
</title>


<style>

*{
    box-sizing:border-box;
}

body{
    margin:0;
    min-height:100vh;
    display:flex;
    align-items:center;
    justify-content:center;
    font-family:
        Arial,
        "Noto Sans Bengali",
        sans-serif;
    background:
        linear-gradient(
            135deg,
            #075e54,
            #0b8f7c
        );
    padding:20px;
}

.box{
    width:min(430px,100%);
    background:white;
    border-radius:18px;
    padding:30px;
    box-shadow:
        0 15px 50px rgba(0,0,0,.2);
}

.logo{
    text-align:center;
    font-size:45px;
}

h1{
    text-align:center;
    margin:8px 0;
    color:#075e54;
    font-size:23px;
}

.subtitle{
    text-align:center;
    color:#777;
    font-size:13px;
    margin-bottom:22px;
}

.message{
    background:#e8f8ef;
    color:#087f5b;
    padding:13px;
    border-radius:9px;
    font-size:13px;
    margin-bottom:16px;
}

label{
    display:block;
    font-weight:bold;
    font-size:13px;
    color:#444;
    margin-bottom:7px;
}

input{
    width:100%;
    padding:12px;
    border:1px solid #d7e0de;
    border-radius:9px;
    font-size:14px;
}

input:focus{
    outline:none;
    border-color:#087f5b;
    box-shadow:
        0 0 0 3px rgba(8,127,91,.08);
}

button{
    width:100%;
    border:0;
    padding:12px;
    margin-top:16px;
    border-radius:9px;
    background:#087f5b;
    color:white;
    font-weight:bold;
    cursor:pointer;
}

button:hover{
    background:#066b4d;
}

.back{
    display:block;
    text-align:center;
    margin-top:18px;
    color:#075e54;
    text-decoration:none;
    font-size:13px;
}

.info{
    background:#f2f8f6;
    border-left:4px solid #087f5b;
    padding:12px;
    margin-bottom:18px;
    border-radius:7px;
    font-size:12px;
    color:#466;
}

</style>

</head>


<body>


<div class="box">

<div class="logo">
    🔐
</div>


<h1>
    Forgot Password
</h1>


<div class="subtitle">
    Ranigonj High School Teacher Portal
</div>


<?php if ($message): ?>

<div class="message">
    <?= e($message) ?>
</div>

<?php endif; ?>


<div class="info">

    আপনার Teacher Account-এর
    <strong>Username অথবা Email</strong>
    দিন।
    <br><br>
    Reset link আপনার account-এর email-এ পাঠানো হবে।

</div>


<form method="POST">

<label>
    Username অথবা Email
</label>


<input
    type="text"
    name="identity"
    placeholder="teacher01 অথবা teacher@email.com"
    required
    autocomplete="username"
>


<button type="submit">
    📧 Send Reset Link
</button>


</form>


<a
    href="login.php"
    class="back"
>
    ← Back to Login
</a>


</div>


</body>

</html>