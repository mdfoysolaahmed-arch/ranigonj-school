<?php

session_start();

// সব session data মুছে ফেলবে
$_SESSION = [];

// Session cookie মুছে ফেলবে
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Session পুরোপুরি destroy
session_destroy();

// Login page-এ ফেরত পাঠাবে
header("Location: login.php");
exit;