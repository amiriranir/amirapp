<?php
// هدایت به callback یکپارچه — برای لینک‌های قبلی درگاه
$query = $_SERVER['QUERY_STRING'] ?? '';
$target = 'payment_callback.php' . ($query !== '' ? ('?' . $query) : '');
header('Location: ' . $target, true, 302);
exit;
