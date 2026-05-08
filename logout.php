<?php
session_start();
// Full cleanup
$_SESSION = array();
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
session_write_close();
session_destroy();
header('Location: login.php');
exit;
?>
<noscript>
<meta http-equiv="refresh" content="0; url=login.php">
<p><a href="login.php">Click here if not redirected</a></p>
</noscript>

?>

