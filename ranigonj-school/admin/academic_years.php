<?php
session_start();
require_once "../config/database.php";

/* =========================
   AUTH CHECK
========================= */
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$allowed_roles = ["super_admin", "exam_admin"];

if (!isset($_SESSION["role"]) || !in_array($_SESSION["role"], $allowed_roles, true)) {
    http_response_code(403);
    exit("Access denied.");
}

/* =========================
   CSRF
========================= */
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["csrf_token"];

/* =========================
   SCHOOL SETTINGS
========================= */
$school = [];

try {
    $stmt = $pdo->query("
        SELECT setting_key, setting_value
        FROM school_settings
        WHERE setting_key IN (
            'school_name',
            'school_address',
            'school_phone',
            'school_email',
            'school_logo'
        )
    ");

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $school[$row["setting_key"]] = $row["setting_value"];
    }
} catch (PDOException $e) {
    $school = [];
}

/* =========================
   LOGO URL
========================= */
function schoolLogoUrl($value)
{
    $value = trim((string)$value);

    if ($value === "") {
        return "";
    }

    if (preg_match("~^https?://~i", $value)) {
        return $value;
    }

    if (strpos($value, "../") === 0) {
        return $value;
    }

    if (strpos($value, "uploads/") === 0) {
        return "../" . $value;
    }

    if (strpos($value, "/uploads/") === 0) {
        return ".." . $value;
    }

    return "../uploads/settings/" . basename($value);
}

$logo_url = schoolLogoUrl($school["school_logo"] ?? "");

/* =========================
   MESSAGE
========================= */
$message = "";
$message_type = "success";

/* =========================
   POST ACTIONS
========================= */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($csrf_token, $_POST["csrf_token"])
    ) {
        $message = "Invalid security token. Please try again.";
        $message_type = "error";
    } else {

        $action = $_POST["action"] ?? "";

        /* =========================
           ADD YEAR
        ========================= */
        if ($action === "add") {

            $year = (int)($_POST["year"] ?? 0);
            $name = trim($_POST["name"] ?? "");
            $status = $_POST["status"] ?? "inactive";

            if ($year < 2000 || $year > 2100) {

                $message = "Please enter a valid academic year.";
                $message_type = "error";

            } elseif ($name === "") {

                $message = "Academic year name is required.";
                $message_type = "error";

            } elseif (!in_array($status, ["active", "inactive"], true)) {

                $message = "Invalid status.";
                $message_type = "error";

            } else {

                try {

                    $check = $pdo->prepare("
                        SELECT id
                        FROM academic_years
                        WHERE year = ?
                        LIMIT 1
                    ");

                    $check->execute([$year]);

                    if ($check->fetch()) {

                        $message = "Academic Year {$year} already exists.";
                        $message_type = "error";

                    } else {

                        $pdo->beginTransaction();

                        /*
                         * Only one academic year should be active.
                         */
                        if ($status === "active") {
                            $pdo->exec("
                                UPDATE academic_years
                                SET status = 'inactive'
                            ");
                        }

                        $stmt = $pdo->prepare("
                            INSERT INTO academic_years
                            (year, name, status)
                            VALUES (?, ?, ?)
                        ");

                        $stmt->execute([
                            $year,
                            $name,
                            $status
                        ]);

                        $pdo->commit();

                        $message = "Academic Year {$year} created successfully.";
                        $message_type = "success";
                    }

                } catch (PDOException $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $message = "Failed to create academic year.";
                    $message_type = "error";
                }
            }
        }

        /* =========================
           EDIT YEAR
        ========================= */
        elseif ($action === "edit") {

            $id = (int)($_POST["id"] ?? 0);
            $year = (int)($_POST["year"] ?? 0);
            $name = trim($_POST["name"] ?? "");
            $status = $_POST["status"] ?? "inactive";

            if ($id <= 0) {

                $message = "Invalid academic year.";
                $message_type = "error";

            } elseif ($year < 2000 || $year > 2100) {

                $message = "Please enter a valid academic year.";
                $message_type = "error";

            } elseif ($name === "") {

                $message = "Academic year name is required.";
                $message_type = "error";

            } elseif (!in_array($status, ["active", "inactive"], true)) {

                $message = "Invalid status.";
                $message_type = "error";

            } else {

                try {

                    $check = $pdo->prepare("
                        SELECT id
                        FROM academic_years
                        WHERE year = ?
                        AND id != ?
                        LIMIT 1
                    ");

                    $check->execute([
                        $year,
                        $id
                    ]);

                    if ($check->fetch()) {

                        $message = "Another academic year with {$year} already exists.";
                        $message_type = "error";

                    } else {

                        $pdo->beginTransaction();

                        if ($status === "active") {
                            $pdo->exec("
                                UPDATE academic_years
                                SET status = 'inactive'
                            ");
                        }

                        $stmt = $pdo->prepare("
                            UPDATE academic_years
                            SET
                                year = ?,
                                name = ?,
                                status = ?
                            WHERE id = ?
                        ");

                        $stmt->execute([
                            $year,
                            $name,
                            $status,
                            $id
                        ]);

                        $pdo->commit();

                        $message = "Academic Year updated successfully.";
                        $message_type = "success";
                    }

                } catch (PDOException $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $message = "Failed to update academic year.";
                    $message_type = "error";
                }
            }
        }

        /* =========================
           TOGGLE STATUS
        ========================= */
        elseif ($action === "toggle") {

            $id = (int)($_POST["id"] ?? 0);

            if ($id <= 0) {

                $message = "Invalid academic year.";
                $message_type = "error";

            } else {

                try {

                    $stmt = $pdo->prepare("
                        SELECT id, year, status
                        FROM academic_years
                        WHERE id = ?
                        LIMIT 1
                    ");

                    $stmt->execute([$id]);

                    $academic_year = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$academic_year) {

                        $message = "Academic year not found.";
                        $message_type = "error";

                    } else {

                        $new_status =
                            $academic_year["status"] === "active"
                            ? "inactive"
                            : "active";

                        $pdo->beginTransaction();

                        if ($new_status === "active") {
                            $pdo->exec("
                                UPDATE academic_years
                                SET status = 'inactive'
                            ");
                        }

                        $update = $pdo->prepare("
                            UPDATE academic_years
                            SET status = ?
                            WHERE id = ?
                        ");

                        $update->execute([
                            $new_status,
                            $id
                        ]);

                        $pdo->commit();

                        $message =
                            "Academic Year {$academic_year["year"]} is now " .
                            ucfirst($new_status) . ".";

                        $message_type = "success";
                    }

                } catch (PDOException $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $message = "Failed to change academic year status.";
                    $message_type = "error";
                }
            }
        }

        /* =========================
           DELETE YEAR
        ========================= */
        elseif ($action === "delete") {

            $id = (int)($_POST["id"] ?? 0);

            if ($id <= 0) {

                $message = "Invalid academic year.";
                $message_type = "error";

            } else {

                try {

                    $stmt = $pdo->prepare("
                        SELECT id, year, status
                        FROM academic_years
                        WHERE id = ?
                        LIMIT 1
                    ");

                    $stmt->execute([$id]);

                    $academic_year = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$academic_year) {

                        $message = "Academic year not found.";
                        $message_type = "error";

                    } elseif ($academic_year["status"] === "active") {

                        $message = "Active academic year cannot be deleted. Make another year active first.";
                        $message_type = "error";

                    } else {

                        /*
                         * Check whether this year is already being used.
                         */
                        $references = [];

                        $tables = [
                            "admissions" => "academic_year_id",
                            "exams" => "academic_year_id",
                            "student_enrollments" => "academic_year_id",
                            "teacher_assignments" => "academic_year_id",
                            "routines" => "academic_year_id",
                            "promotions_from" => "from_academic_year_id",
                            "promotions_to" => "to_academic_year_id"
                        ];

                        foreach ($tables as $table => $column) {

                            $real_table = $table;

                            if ($table === "promotions_from" || $table === "promotions_to") {
                                $real_table = "promotions";
                            }

                            $check = $pdo->prepare("
                                SELECT COUNT(*)
                                FROM `{$real_table}`
                                WHERE `{$column}` = ?
                            ");

                            $check->execute([$id]);

                            if ((int)$check->fetchColumn() > 0) {
                                $references[] = $table;
                            }
                        }

                        if (!empty($references)) {

                            $message =
                                "This academic year is already used in the system. " .
                                "It cannot be deleted.";

                            $message_type = "error";

                        } else {

                            $delete = $pdo->prepare("
                                DELETE FROM academic_years
                                WHERE id = ?
                            ");

                            $delete->execute([$id]);

                            $message =
                                "Academic Year {$academic_year["year"]} deleted successfully.";

                            $message_type = "success";
                        }
                    }

                } catch (PDOException $e) {

                    $message = "This academic year cannot be deleted because it is being used.";
                    $message_type = "error";
                }
            }
        }
    }
}

/* =========================
   LOAD YEARS
========================= */
$stmt = $pdo->query("
    SELECT
        id,
        year,
        name,
        status,
        created_at
    FROM academic_years
    ORDER BY year DESC
");

$academic_years = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   STATS
========================= */
$total_years = count($academic_years);

$active_years = 0;
$inactive_years = 0;

foreach ($academic_years as $ay) {

    if ($ay["status"] === "active") {
        $active_years++;
    } else {
        $inactive_years++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Academic Year Management | <?= htmlspecialchars($school["school_name"] ?? "Ranigonj High School") ?></title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family:
        Inter,
        "Segoe UI",
        Arial,
        sans-serif;
    background:
        linear-gradient(135deg, #eef4ff, #f8fbff);
    color: #172033;
}

.container {
    width: min(1450px, 94%);
    margin: 35px auto;
}

/* HEADER */

.header {
    background:
        linear-gradient(135deg, #111b35, #233f8f);
    color: white;
    border-radius: 26px;
    padding: 28px 32px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
    box-shadow: 0 20px 50px rgba(25, 45, 90, .18);
}

.brand {
    display: flex;
    align-items: center;
    gap: 20px;
}

.logo {
    width: 78px;
    height: 78px;
    border-radius: 20px;
    background: white;
    padding: 8px;
    object-fit: contain;
}

.logo-fallback {
    width: 78px;
    height: 78px;
    border-radius: 20px;
    background: white;
    color: #1e3a8a;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 34px;
}

.header h1 {
    margin: 0;
    font-size: 30px;
}

.header p {
    margin: 7px 0 0;
    color: #d7e2ff;
}

.header-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.btn {
    border: 0;
    text-decoration: none;
    cursor: pointer;
    border-radius: 13px;
    padding: 12px 18px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: .2s;
}

.btn:hover {
    transform: translateY(-2px);
}

.btn-light {
    background: rgba(255,255,255,.14);
    color: white;
    border: 1px solid rgba(255,255,255,.2);
}

.btn-primary {
    background: #315fe8;
    color: white;
}

.btn-success {
    background: #16a66a;
    color: white;
}

.btn-warning {
    background: #f59e0b;
    color: white;
}

.btn-danger {
    background: #dc3545;
    color: white;
}

.btn-gray {
    background: #edf1f7;
    color: #26344f;
}

/* MESSAGE */

.message {
    margin-top: 22px;
    padding: 16px 20px;
    border-radius: 15px;
    font-weight: 700;
}

.message.success {
    background: #e9fbf2;
    border: 1px solid #a7e9c8;
    color: #087443;
}

.message.error {
    background: #fff0f1;
    border: 1px solid #ffc2c7;
    color: #b4232d;
}

/* STATS */

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin: 25px 0;
}

.stat {
    background: white;
    border: 1px solid #e1e8f3;
    border-radius: 20px;
    padding: 23px;
    box-shadow: 0 10px 30px rgba(31, 54, 95, .07);
}

.stat-title {
    color: #718096;
    font-size: 14px;
    font-weight: 700;
}

.stat-value {
    margin-top: 8px;
    font-size: 32px;
    font-weight: 800;
    color: #1e3a8a;
}

/* MAIN GRID */

.grid {
    display: grid;
    grid-template-columns: 380px 1fr;
    gap: 22px;
}

.card {
    background: white;
    border: 1px solid #e1e8f3;
    border-radius: 23px;
    box-shadow: 0 12px 35px rgba(31, 54, 95, .07);
    overflow: hidden;
}

.card-header {
    padding: 23px 25px;
    border-bottom: 1px solid #e8edf5;
}

.card-header h2 {
    margin: 0;
    font-size: 21px;
}

.card-header p {
    margin: 6px 0 0;
    color: #718096;
    font-size: 14px;
}

.card-body {
    padding: 25px;
}

/* FORM */

.form-group {
    margin-bottom: 18px;
}

.form-group label {
    display: block;
    font-weight: 700;
    margin-bottom: 8px;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #ccd6e5;
    border-radius: 12px;
    font-size: 15px;
    outline: none;
    background: #fbfdff;
}

.form-group input:focus,
.form-group select:focus {
    border-color: #315fe8;
    box-shadow: 0 0 0 4px rgba(49,95,232,.09);
}

.full-btn {
    width: 100%;
}

/* TABLE */

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th,
td {
    padding: 15px 14px;
    text-align: left;
    border-bottom: 1px solid #edf1f6;
    white-space: nowrap;
}

th {
    background: #f6f8fc;
    color: #4a5872;
    font-size: 13px;
    text-transform: uppercase;
}

td {
    font-size: 14px;
}

.year-number {
    font-size: 18px;
    font-weight: 800;
    color: #1e3a8a;
}

.badge {
    display: inline-flex;
    padding: 6px 11px;
    border-radius: 30px;
    font-size: 12px;
    font-weight: 800;
}

.badge-active {
    background: #dcfce9;
    color: #087443;
}

.badge-inactive {
    background: #edf1f7;
    color: #68758b;
}

.actions {
    display: flex;
    gap: 7px;
}

.actions form {
    display: inline;
}

.small-btn {
    padding: 8px 11px;
    border-radius: 9px;
    font-size: 12px;
}

/* EMPTY */

.empty {
    text-align: center;
    padding: 55px 20px;
    color: #718096;
}

.empty-icon {
    font-size: 48px;
    margin-bottom: 10px;
}

/* RESPONSIVE */

@media (max-width: 1000px) {

    .grid {
        grid-template-columns: 1fr;
    }

    .stats {
        grid-template-columns: repeat(3, 1fr);
    }

}

@media (max-width: 700px) {

    .container {
        width: 94%;
        margin: 20px auto;
    }

    .header {
        flex-direction: column;
        align-items: flex-start;
        padding: 23px;
    }

    .header h1 {
        font-size: 24px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .header-actions {
        width: 100%;
    }

    .header-actions .btn {
        flex: 1;
    }

    .actions {
        flex-direction: column;
    }

}

</style>
</head>

<body>

<div class="container">

    <!-- HEADER -->

    <div class="header">

        <div class="brand">

            <?php if (!empty($logo_url)): ?>

                <img
                    src="<?= htmlspecialchars($logo_url) ?>"
                    class="logo"
                    alt="School Logo"
                    onerror="this.style.display='none';"
                >

            <?php else: ?>

                <div class="logo-fallback">
                    🏫
                </div>

            <?php endif; ?>

            <div>

                <h1>📅 Academic Year Management</h1>

                <p>
                    <?= htmlspecialchars($school["school_name"] ?? "Ranigonj High School") ?>
                </p>

            </div>

        </div>

        <div class="header-actions">

            <a href="dashboard.php" class="btn btn-light">
                🏠 Dashboard
            </a>

            <a href="promotions.php" class="btn btn-light">
                🎓 Promotions
            </a>

        </div>

    </div>


    <!-- MESSAGE -->

    <?php if ($message !== ""): ?>

        <div class="message <?= $message_type ?>">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>


    <!-- STATS -->

    <div class="stats">

        <div class="stat">
            <div class="stat-title">
                📚 Total Academic Years
            </div>

            <div class="stat-value">
                <?= $total_years ?>
            </div>
        </div>

        <div class="stat">
            <div class="stat-title">
                🟢 Active Year
            </div>

            <div class="stat-value">
                <?= $active_years ?>
            </div>
        </div>

        <div class="stat">
            <div class="stat-title">
                ⚪ Inactive Years
            </div>

            <div class="stat-value">
                <?= $inactive_years ?>
            </div>
        </div>

    </div>


    <!-- MAIN -->

    <div class="grid">

        <!-- ADD -->

        <div class="card">

            <div class="card-header">

                <h2>➕ Add Academic Year</h2>

                <p>
                    Create a new academic session.
                </p>

            </div>

            <div class="card-body">

                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($csrf_token) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="add"
                    >

                    <div class="form-group">

                        <label>
                            Academic Year
                        </label>

                        <input
                            type="number"
                            name="year"
                            min="2000"
                            max="2100"
                            placeholder="e.g. 2027"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            Name
                        </label>

                        <input
                            type="text"
                            name="name"
                            placeholder="e.g. 2027 Academic Year"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>
                            Status
                        </label>

                        <select name="status">

                            <option value="inactive">
                                Inactive
                            </option>

                            <option value="active">
                                Active
                            </option>

                        </select>

                    </div>


                    <button
                        type="submit"
                        class="btn btn-primary full-btn"
                    >
                        ➕ Create Academic Year
                    </button>

                </form>

            </div>

        </div>


        <!-- LIST -->

        <div class="card">

            <div class="card-header">

                <h2>📋 Academic Years</h2>

                <p>
                    Manage all academic sessions of the school.
                </p>

            </div>

            <div class="table-wrap">

                <?php if (empty($academic_years)): ?>

                    <div class="empty">

                        <div class="empty-icon">
                            📅
                        </div>

                        No academic year found.

                    </div>

                <?php else: ?>

                    <table>

                        <thead>

                            <tr>

                                <th>
                                    Year
                                </th>

                                <th>
                                    Name
                                </th>

                                <th>
                                    Status
                                </th>

                                <th>
                                    Created
                                </th>

                                <th>
                                    Actions
                                </th>

                            </tr>

                        </thead>

                        <tbody>

                        <?php foreach ($academic_years as $ay): ?>

                            <tr>

                                <td>

                                    <div class="year-number">
                                        <?= htmlspecialchars($ay["year"]) ?>
                                    </div>

                                </td>


                                <td>
                                    <?= htmlspecialchars($ay["name"]) ?>
                                </td>


                                <td>

                                    <?php if ($ay["status"] === "active"): ?>

                                        <span class="badge badge-active">
                                            ● Active
                                        </span>

                                    <?php else: ?>

                                        <span class="badge badge-inactive">
                                            ● Inactive
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <td>

                                    <?= date(
                                        "d M Y",
                                        strtotime($ay["created_at"])
                                    ) ?>

                                </td>


                                <td>

                                    <div class="actions">

                                        <!-- EDIT -->

                                        <button
                                            type="button"
                                            class="btn btn-warning small-btn"
                                            onclick='editYear(
                                                <?= json_encode($ay["id"]) ?>,
                                                <?= json_encode($ay["year"]) ?>,
                                                <?= json_encode($ay["name"]) ?>,
                                                <?= json_encode($ay["status"]) ?>
                                            )'
                                        >
                                            ✏️ Edit
                                        </button>


                                        <!-- TOGGLE -->

                                        <form method="POST">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($csrf_token) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="toggle"
                                            >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int)$ay["id"] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn btn-success small-btn"
                                                onclick="return confirm('Change academic year status?')"
                                            >
                                                <?= $ay["status"] === "active" ? "⏸ Deactivate" : "▶ Activate" ?>
                                            </button>

                                        </form>


                                        <!-- DELETE -->

                                        <form method="POST">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($csrf_token) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="delete"
                                            >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int)$ay["id"] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn btn-danger small-btn"
                                                onclick="return confirm('Are you sure you want to delete this academic year?')"
                                            >
                                                🗑 Delete
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                <?php endif; ?>

            </div>

        </div>

    </div>

</div>


<script>

function editYear(id, year, name, status) {

    const newYear = prompt(
        "Academic Year:",
        year
    );

    if (newYear === null) {
        return;
    }

    const newName = prompt(
        "Academic Year Name:",
        name
    );

    if (newName === null) {
        return;
    }

    const newStatus = confirm(
        "Press OK to make this Academic Year ACTIVE.\n\n" +
        "Press Cancel to keep it INACTIVE."
    )
        ? "active"
        : "inactive";


    const form = document.createElement("form");

    form.method = "POST";

    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="id" value="${id}">
        <input type="hidden" name="year" value="${newYear}">
        <input type="hidden" name="name" value="${newName}">
        <input type="hidden" name="status" value="${newStatus}">
    `;

    document.body.appendChild(form);

    form.submit();
}

</script>

</body>
</html>