<?php

session_start();

/* =========================================
   CLEAR ALL SESSION VARIABLES
========================================= */

$_SESSION = [];

/* =========================================
   EXPIRE SESSION COOKIE
========================================= */

if (ini_get('session.use_cookies')) {

    $cookieParameters = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $cookieParameters['path'],
        $cookieParameters['domain'],
        $cookieParameters['secure'],
        $cookieParameters['httponly']
    );

}

/* =========================================
   DESTROY SESSION
========================================= */

session_destroy();

/* =========================================
   REDIRECT TO HOMEPAGE
========================================= */

header("Location: index.php");
exit;

?>