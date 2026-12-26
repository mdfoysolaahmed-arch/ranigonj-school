<?php

session_start();
require_once "../config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$resultId = (int)($_GET["id"] ?? 0);

if ($resultId <= 0) {
    header("Location: results.php");
    exit;
}

try {

    // Result আছে কি না চেক
    $stmt = $pdo->prepare("
        SELECT exam_id, student_id
        FROM results
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$resultId]);

    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$result) {
        die("Result পাওয়া যায়নি।");
    }

    $examId = (int)$result["exam_id"];

    /*
    |--------------------------------------------------------------------------
    | Delete Subject Marks
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        DELETE FROM marks
        WHERE exam_id = ?
        AND student_id = ?
    ");

    $stmt->execute([
        $result["exam_id"],
        $result["student_id"]
    ]);


    /*
    |--------------------------------------------------------------------------
    | Delete Result
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        DELETE FROM results
        WHERE id = ?
    ");

    $stmt->execute([$resultId]);


    /*
    |--------------------------------------------------------------------------
    | Back to Results
    |--------------------------------------------------------------------------
    */

    header(
        "Location: results.php?exam_id=" .
        $examId .
        "&deleted=1"
    );

    exit;


} catch (PDOException $e) {

    die(
        "Database Error: " .
        htmlspecialchars($e->getMessage())
    );
}