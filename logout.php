<?php
session_start();
session_unset();
session_destroy();
// Use JS redirect so we can clear the tab token from sessionStorage first
?>
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8">
<script>
sessionStorage.removeItem('a360_tab_token');
window.location.replace('<?= 'http://localhost/academia360/login.php' ?>');
</script>
</head>
<body></body>
</html>
