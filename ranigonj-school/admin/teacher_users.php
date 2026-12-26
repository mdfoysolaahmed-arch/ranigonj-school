<?php

session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Only Admins can manage teacher accounts
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT role
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$_SESSION["user_id"]]);

$currentRole = $stmt->fetchColumn();

if (!in_array($currentRole, ["super_admin", "exam_admin"], true)) {
    http_response_code(403);
    exit("Access Denied");
}


/*
|--------------------------------------------------------------------------
| Helper
|--------------------------------------------------------------------------
*/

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
| CSRF
|--------------------------------------------------------------------------
*/

if (empty($_SESSION["csrf_teacher_users"])) {
    $_SESSION["csrf_teacher_users"] =
        bin2hex(random_bytes(32));
}

$csrf =
    $_SESSION["csrf_teacher_users"];


/*
|--------------------------------------------------------------------------
| Database Migration
|
| Add teacher_id to users table if it doesn't exist.
|--------------------------------------------------------------------------
*/

try {

    $checkColumn = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND COLUMN_NAME = 'teacher_id'
    ");

    $checkColumn->execute();

    $hasTeacherId =
        (int)$checkColumn->fetchColumn() > 0;


    if (!$hasTeacherId) {

        $pdo->exec("
            ALTER TABLE users
            ADD COLUMN teacher_id INT UNSIGNED NULL
            AFTER id
        ");

        $pdo->exec("
            ALTER TABLE users
            ADD INDEX idx_users_teacher_id (teacher_id)
        ");
    }


    /*
    |--------------------------------------------------------------------------
    | Check Foreign Key
    |--------------------------------------------------------------------------
    */

    $checkFK = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users'
        AND COLUMN_NAME = 'teacher_id'
        AND REFERENCED_TABLE_NAME = 'teachers'
        AND REFERENCED_COLUMN_NAME = 'id'
    ");

    $checkFK->execute();

    $hasFK =
        (int)$checkFK->fetchColumn() > 0;


    if (!$hasFK) {

        $pdo->exec("
            ALTER TABLE users
            ADD CONSTRAINT fk_users_teacher
            FOREIGN KEY (teacher_id)
            REFERENCES teachers(id)
            ON DELETE SET NULL
            ON UPDATE CASCADE
        ");
    }

} catch (PDOException $e) {

    die(
        "Teacher account database setup failed: "
        . e($e->getMessage())
    );
}


/*
|--------------------------------------------------------------------------
| Messages
|--------------------------------------------------------------------------
*/

$message = "";
$error = "";


/*
|--------------------------------------------------------------------------
| POST Actions
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals(
            $_SESSION["csrf_teacher_users"],
            $_POST["csrf_token"]
        )
    ) {
        $error = "Invalid security token.";
    } else {

        $action =
            $_POST["action"] ?? "";


        /*
        |--------------------------------------------------------------------------
        | CREATE TEACHER ACCOUNT
        |--------------------------------------------------------------------------
        */

        if ($action === "create") {

            $teacherId =
                (int)($_POST["teacher_id"] ?? 0);

            $username =
                trim($_POST["username"] ?? "");

            $password =
                $_POST["password"] ?? "";

            $confirmPassword =
                $_POST["confirm_password"] ?? "";

            /*
            |--------------------------------------------------------------------------
            | Get Teacher
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    teacher_id,
                    name,
                    email,
                    status
                FROM teachers
                WHERE id = ?
                LIMIT 1
            ");

            $stmt->execute([$teacherId]);

            $teacher =
                $stmt->fetch(PDO::FETCH_ASSOC);


            if (!$teacher) {

                $error =
                    "সঠিক Teacher নির্বাচন করুন।";

            } elseif ($teacher["status"] !== "active") {

                $error =
                    "Inactive Teacher-এর account তৈরি করা যাবে না।";

            } elseif (
                !preg_match(
                    '/^[A-Za-z0-9._-]{3,50}$/',
                    $username
                )
            ) {

                $error =
                    "Username 3-50 characters হতে হবে।";

            } elseif (strlen($password) < 8) {

                $error =
                    "Password কমপক্ষে 8 characters হতে হবে।";

            } elseif ($password !== $confirmPassword) {

                $error =
                    "Password এবং Confirm Password মিলছে না।";

            } else {

                /*
                |--------------------------------------------------------------------------
                | Check Teacher Already Has Account
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE teacher_id = ?
                    LIMIT 1
                ");

                $stmt->execute([
                    $teacherId
                ]);

                $existingTeacherAccount =
                    $stmt->fetchColumn();


                if ($existingTeacherAccount) {

                    $error =
                        "এই Teacher-এর ইতিমধ্যে Login Account আছে।";

                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | Check Username
                    |--------------------------------------------------------------------------
                    */

                    $stmt = $pdo->prepare("
                        SELECT id
                        FROM users
                        WHERE username = ?
                        LIMIT 1
                    ");

                    $stmt->execute([
                        $username
                    ]);

                    if ($stmt->fetch()) {

                        $error =
                            "এই Username ইতিমধ্যে ব্যবহার করা হয়েছে।";

                    } else {

                        /*
                        |--------------------------------------------------------------------------
                        | Email
                        |--------------------------------------------------------------------------
                        */

                        $email =
                            !empty($teacher["email"])
                                ? trim($teacher["email"])
                                : null;


                        /*
                        |--------------------------------------------------------------------------
                        | Check Email
                        |--------------------------------------------------------------------------
                        */

                        if ($email !== null) {

                            $stmt = $pdo->prepare("
                                SELECT id
                                FROM users
                                WHERE email = ?
                                LIMIT 1
                            ");

                            $stmt->execute([
                                $email
                            ]);

                            if ($stmt->fetch()) {
                                $email = null;
                            }
                        }


                        /*
                        |--------------------------------------------------------------------------
                        | Create Account
                        |--------------------------------------------------------------------------
                        */

                        try {

                            $passwordHash =
                                password_hash(
                                    $password,
                                    PASSWORD_DEFAULT
                                );

                            $stmt = $pdo->prepare("
                                INSERT INTO users
                                (
                                    name,
                                    teacher_id,
                                    username,
                                    email,
                                    password,
                                    role,
                                    status,
                                    created_at
                                )
                                VALUES
                                (
                                    ?,
                                    ?,
                                    ?,
                                    ?,
                                    ?,
                                    'teacher',
                                    'active',
                                    NOW()
                                )
                            ");

                            $stmt->execute([
                                $teacher["name"],
                                $teacher["id"],
                                $username,
                                $email,
                                $passwordHash
                            ]);

                            header(
                                "Location: teacher_users.php?success=created"
                            );

                            exit;

                        } catch (PDOException $e) {

                            $error =
                                "Teacher account তৈরি করা যায়নি।";
                        }
                    }
                }
            }
        }


        /*
        |--------------------------------------------------------------------------
        | RESET PASSWORD
        |--------------------------------------------------------------------------
        */

        elseif ($action === "reset_password") {

            $userId =
                (int)($_POST["user_id"] ?? 0);

            $newPassword =
                $_POST["new_password"] ?? "";

            $confirmPassword =
                $_POST["confirm_password"] ?? "";


            if ($userId <= 0) {

                $error =
                    "Invalid user.";

            } elseif (strlen($newPassword) < 8) {

                $error =
                    "Password কমপক্ষে 8 characters হতে হবে।";

            } elseif (
                $newPassword !== $confirmPassword
            ) {

                $error =
                    "Password মিলছে না।";

            } else {

                $stmt = $pdo->prepare("
                    UPDATE users

                    SET
                        password = ?

                    WHERE id = ?
                    AND role = 'teacher'
                ");

                $stmt->execute([
                    password_hash(
                        $newPassword,
                        PASSWORD_DEFAULT
                    ),
                    $userId
                ]);

                header(
                    "Location: teacher_users.php?success=password"
                );

                exit;
            }
        }


        /*
        |--------------------------------------------------------------------------
        | TOGGLE ACCOUNT
        |--------------------------------------------------------------------------
        */

        elseif ($action === "toggle") {

            $userId =
                (int)($_POST["user_id"] ?? 0);


            if ($userId <= 0) {

                $error =
                    "Invalid user.";

            } else {

                $stmt = $pdo->prepare("
                    SELECT status
                    FROM users
                    WHERE id = ?
                    AND role = 'teacher'
                    LIMIT 1
                ");

                $stmt->execute([
                    $userId
                ]);

                $status =
                    $stmt->fetchColumn();


                if ($status) {

                    $newStatus =
                        $status === "active"
                            ? "inactive"
                            : "active";

                    $stmt = $pdo->prepare("
                        UPDATE users

                        SET
                            status = ?

                        WHERE id = ?
                        AND role = 'teacher'
                    ");

                    $stmt->execute([
                        $newStatus,
                        $userId
                    ]);
                }

                header(
                    "Location: teacher_users.php?success=status"
                );

                exit;
            }
        }
    }
}


/*
|--------------------------------------------------------------------------
| Success Messages
|--------------------------------------------------------------------------
*/

if (isset($_GET["success"])) {

    switch ($_GET["success"]) {

        case "created":
            $message =
                "Teacher Login Account সফলভাবে তৈরি হয়েছে।";
            break;

        case "password":
            $message =
                "Teacher password সফলভাবে পরিবর্তন হয়েছে।";
            break;

        case "status":
            $message =
                "Teacher account status পরিবর্তন হয়েছে।";
            break;
    }
}


/*
|--------------------------------------------------------------------------
| Load Active Teachers Without Account
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        t.id,
        t.teacher_id,
        t.name,
        t.designation,
        t.subject,
        t.email

    FROM teachers t

    LEFT JOIN users u
        ON u.teacher_id = t.id

    WHERE t.status = 'active'
    AND u.id IS NULL

    ORDER BY t.name ASC
");

$teachersWithoutAccount =
    $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Load Teacher Accounts
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        u.id,
        u.name,
        u.username,
        u.email,
        u.status,
        u.created_at,

        t.teacher_id AS teacher_code,
        t.designation,
        t.subject,
        t.photo

    FROM users u

    INNER JOIN teachers t
        ON t.id = u.teacher_id

    WHERE u.role = 'teacher'

    ORDER BY t.name ASC
");

$teacherAccounts =
    $stmt->fetchAll(PDO::FETCH_ASSOC);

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
    Teacher Login Accounts
</title>


<style>

*{
    box-sizing:border-box;
}

body{
    margin:0;
    font-family:
        Arial,
        "Noto Sans Bengali",
        sans-serif;
    background:#f3f7f6;
    color:#1f2937;
}

.header{
    background:
        linear-gradient(
            135deg,
            #075e54,
            #0b8f7c
        );
    color:white;
    padding:16px 25px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:15px;
    box-shadow:
        0 4px 15px rgba(0,0,0,.12);
}

.header-left{
    display:flex;
    align-items:center;
    gap:12px;
}

.icon{
    width:44px;
    height:44px;
    border-radius:12px;
    background:rgba(255,255,255,.15);
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:22px;
}

.header h1{
    margin:0;
    font-size:19px;
}

.header small{
    opacity:.8;
}

.back{
    color:white;
    text-decoration:none;
    background:rgba(0,0,0,.18);
    padding:9px 13px;
    border-radius:8px;
    font-size:13px;
}

.container{
    width:min(1200px,94%);
    margin:25px auto 50px;
}

.message{
    background:#e8f8ef;
    color:#087f5b;
    padding:13px 15px;
    border-radius:10px;
    margin-bottom:18px;
}

.error{
    background:#ffe8e8;
    color:#c92a2a;
    padding:13px 15px;
    border-radius:10px;
    margin-bottom:18px;
}

.card{
    background:white;
    border-radius:17px;
    padding:22px;
    margin-bottom:20px;
    border:1px solid #e4ebe9;
    box-shadow:
        0 5px 20px rgba(0,0,0,.05);
}

.card h2{
    margin:0 0 18px;
    color:#075e54;
    font-size:19px;
}

.form-grid{
    display:grid;
    grid-template-columns:
        repeat(3,1fr);
    gap:15px;
}

.form-group label{
    display:block;
    font-size:13px;
    font-weight:bold;
    margin-bottom:6px;
    color:#4b5563;
}

.form-group input,
.form-group select{
    width:100%;
    padding:11px 12px;
    border:1px solid #d8e1df;
    border-radius:9px;
    background:white;
    font-size:14px;
}

.form-group input:focus,
.form-group select:focus{
    outline:none;
    border-color:#087f5b;
    box-shadow:
        0 0 0 3px rgba(8,127,91,.08);
}

.help{
    color:#7b8794;
    font-size:11px;
    margin-top:5px;
}

.btn-create{
    border:0;
    margin-top:18px;
    padding:12px 20px;
    border-radius:9px;
    background:#087f5b;
    color:white;
    font-weight:bold;
    cursor:pointer;
}

.btn-create:hover{
    background:#066b4d;
}

.table-wrap{
    overflow-x:auto;
}

table{
    width:100%;
    min-width:950px;
    border-collapse:collapse;
}

th,
td{
    padding:12px 10px;
    border-bottom:1px solid #edf1f0;
    text-align:left;
}

th{
    background:#f7faf9;
    font-size:12px;
    color:#4b5563;
}

td{
    font-size:13px;
}

.teacher-name{
    font-weight:bold;
    color:#075e54;
}

.teacher-id{
    color:#8a94a6;
    font-size:11px;
    margin-top:3px;
}

.status{
    display:inline-block;
    padding:5px 9px;
    border-radius:20px;
    font-size:11px;
    font-weight:bold;
}

.active{
    background:#e7f8ef;
    color:#087f5b;
}

.inactive{
    background:#ffe8e8;
    color:#c92a2a;
}

.action-form{
    display:inline-block;
    margin:2px;
}

.action-btn{
    border:0;
    padding:7px 10px;
    border-radius:7px;
    cursor:pointer;
    font-size:11px;
    font-weight:bold;
}

.reset{
    background:#e8f1ff;
    color:#1864ab;
}

.toggle{
    background:#fff4d6;
    color:#9a6500;
}

.empty{
    text-align:center;
    padding:30px;
    color:#7b8794;
}

.info{
    background:#f0f7f5;
    border-left:4px solid #087f5b;
    padding:13px 15px;
    border-radius:8px;
    color:#075e54;
    font-size:13px;
    margin-bottom:18px;
}

.modal{
    display:none;
    position:fixed;
    inset:0;
    background:rgba(0,0,0,.55);
    align-items:center;
    justify-content:center;
    padding:20px;
    z-index:999;
}

.modal-box{
    background:white;
    width:min(430px,100%);
    border-radius:15px;
    padding:22px;
}

.modal-box h3{
    margin:0 0 17px;
    color:#075e54;
}

.modal-box input{
    width:100%;
    padding:11px;
    margin-bottom:12px;
    border:1px solid #d8e1df;
    border-radius:8px;
}

.modal-actions{
    display:flex;
    gap:8px;
}

.modal-actions button{
    border:0;
    padding:10px 15px;
    border-radius:8px;
    cursor:pointer;
    font-weight:bold;
}

.confirm{
    background:#087f5b;
    color:white;
}

.cancel{
    background:#eee;
    color:#333;
}

@media(max-width:850px){

    .form-grid{
        grid-template-columns:
            1fr 1fr;
    }
}

@media(max-width:600px){

    .header{
        padding:13px 15px;
    }

    .header h1{
        font-size:16px;
    }

    .header small{
        display:none;
    }

    .container{
        width:92%;
    }

    .card{
        padding:17px;
    }

    .form-grid{
        grid-template-columns:1fr;
    }
}

</style>

</head>


<body>


<header class="header">

    <div class="header-left">

        <div class="icon">
            👨‍🏫
        </div>

        <div>

            <h1>
                Teacher Login Accounts
            </h1>

            <small>
                Ranigonj High School Administration
            </small>

        </div>

    </div>


    <a
        href="dashboard.php"
        class="back"
    >
        ← Dashboard
    </a>

</header>


<div class="container">


<?php if ($message): ?>

<div class="message">
    ✅ <?= e($message) ?>
</div>

<?php endif; ?>


<?php if ($error): ?>

<div class="error">
    ❌ <?= e($error) ?>
</div>

<?php endif; ?>


<div class="info">

    🔐 এখানে একজন Teacher-এর জন্য একটি Login Account তৈরি করা যাবে।
    Account তৈরি হলে সেটি সরাসরি নির্দিষ্ট Teacher-এর সাথে যুক্ত থাকবে।
    পরে Marks Entry System-এ এই link ব্যবহার করে Teacher-এর assigned
    Class, Section এবং Subject অনুযায়ী permission দেওয়া হবে।

</div>


<!--
|--------------------------------------------------------------------------
| Create Account
|--------------------------------------------------------------------------
-->

<div class="card">

<h2>
    ➕ Create Teacher Login
</h2>


<?php if (count($teachersWithoutAccount) > 0): ?>


<form method="POST">

<input
    type="hidden"
    name="csrf_token"
    value="<?= e($csrf) ?>"
>

<input
    type="hidden"
    name="action"
    value="create"
>


<div class="form-grid">


<div class="form-group">

<label>
    👨‍🏫 Teacher
</label>

<select
    name="teacher_id"
    required
>

<option value="">
    Select Teacher
</option>


<?php foreach (
    $teachersWithoutAccount
    as $teacher
): ?>

<option
    value="<?= (int)$teacher["id"] ?>"
>

<?= e($teacher["name"]) ?>

— ID:
<?= e($teacher["teacher_id"]) ?>

</option>

<?php endforeach; ?>

</select>

</div>


<div class="form-group">

<label>
    Username
</label>

<input
    type="text"
    name="username"
    placeholder="teacher01"
    minlength="3"
    maxlength="50"
    pattern="[A-Za-z0-9._-]+"
    required
>

<div class="help">
    English letters, numbers, dot, underscore, hyphen
</div>

</div>


<div class="form-group">

<label>
    Password
</label>

<input
    type="password"
    name="password"
    minlength="8"
    placeholder="Minimum 8 characters"
    required
>

</div>


<div class="form-group">

<label>
    Confirm Password
</label>

<input
    type="password"
    name="confirm_password"
    minlength="8"
    placeholder="Retype password"
    required
>

</div>


</div>


<button
    type="submit"
    class="btn-create"
>
    🔐 Create Teacher Account
</button>


</form>


<?php else: ?>

<div class="empty">

    ✅ বর্তমানে Account তৈরি করার মতো কোনো Active Teacher নেই।
    <br>
    অথবা সকল Active Teacher-এর Login Account ইতিমধ্যে তৈরি করা হয়েছে।

</div>

<?php endif; ?>

</div>


<!--
|--------------------------------------------------------------------------
| Existing Accounts
|--------------------------------------------------------------------------
-->

<div class="card">

<h2>
    👨‍🏫 Teacher Login Accounts
</h2>


<?php if (count($teacherAccounts) > 0): ?>


<div class="table-wrap">

<table>

<thead>

<tr>

<th>
    Teacher
</th>

<th>
    Username
</th>

<th>
    Email
</th>

<th>
    Subject
</th>

<th>
    Account Status
</th>

<th>
    Created
</th>

<th>
    Action
</th>

</tr>

</thead>


<tbody>


<?php foreach (
    $teacherAccounts
    as $account
): ?>


<tr>


<td>

<div class="teacher-name">
    <?= e($account["name"]) ?>
</div>

<div class="teacher-id">
    Teacher ID:
    <?= e($account["teacher_code"]) ?>
</div>

</td>


<td>
    <strong>
        <?= e($account["username"]) ?>
    </strong>
</td>


<td>
    <?= e($account["email"] ?: "—") ?>
</td>


<td>
    <?= e($account["subject"] ?: "—") ?>
</td>


<td>

<span
    class="status <?= e($account["status"]) ?>"
>

<?= $account["status"] === "active"
    ? "Active"
    : "Inactive" ?>

</span>

</td>


<td>
    <?= e(
        date(
            "d M Y",
            strtotime($account["created_at"])
        )
    ) ?>
</td>


<td>


<button
    type="button"
    class="action-btn reset"
    onclick="openReset(
        <?= (int)$account["id"] ?>,
        '<?= e($account["name"]) ?>'
    )"
>
    🔑 Reset Password
</button>


<form
    method="POST"
    class="action-form"
>

<input
    type="hidden"
    name="csrf_token"
    value="<?= e($csrf) ?>"
>

<input
    type="hidden"
    name="action"
    value="toggle"
>

<input
    type="hidden"
    name="user_id"
    value="<?= (int)$account["id"] ?>"
>

<button
    type="submit"
    class="action-btn toggle"
    onclick="
        return confirm(
            'এই Teacher account-এর status পরিবর্তন করতে চান?'
        )
    "
>

<?= $account["status"] === "active"
    ? "⛔ Disable"
    : "✅ Enable" ?>

</button>

</form>


</td>


</tr>


<?php endforeach; ?>


</tbody>

</table>

</div>


<?php else: ?>


<div class="empty">

    এখনো কোনো Teacher Login Account তৈরি করা হয়নি।

</div>


<?php endif; ?>


</div>


</div>


<!--
|--------------------------------------------------------------------------
| Reset Password Modal
|--------------------------------------------------------------------------
-->

<div
    id="resetModal"
    class="modal"
>

<div class="modal-box">

<h3>
    🔑 Reset Teacher Password
</h3>

<p
    id="resetTeacherName"
    style="
        font-size:13px;
        color:#666;
        margin-bottom:15px;
    "
></p>


<form method="POST">

<input
    type="hidden"
    name="csrf_token"
    value="<?= e($csrf) ?>"
>

<input
    type="hidden"
    name="action"
    value="reset_password"
>

<input
    type="hidden"
    name="user_id"
    id="resetUserId"
>


<input
    type="password"
    name="new_password"
    placeholder="New Password"
    minlength="8"
    required
>


<input
    type="password"
    name="confirm_password"
    placeholder="Confirm New Password"
    minlength="8"
    required
>


<div class="modal-actions">

<button
    type="submit"
    class="confirm"
>
    🔐 Update Password
</button>


<button
    type="button"
    class="cancel"
    onclick="closeReset()"
>
    Cancel
</button>

</div>


</form>

</div>

</div>


<script>

function openReset(userId, teacherName)
{
    document.getElementById(
        "resetModal"
    ).style.display = "flex";

    document.getElementById(
        "resetUserId"
    ).value = userId;

    document.getElementById(
        "resetTeacherName"
    ).innerText =
        "Teacher: " + teacherName;
}


function closeReset()
{
    document.getElementById(
        "resetModal"
    ).style.display = "none";
}


window.addEventListener(
    "click",
    function(event)
    {
        const modal =
            document.getElementById(
                "resetModal"
            );

        if (event.target === modal) {
            closeReset();
        }
    }
);

</script>


</body>

</html>