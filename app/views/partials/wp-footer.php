<?php
$eWpF = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
$now = $now->modify('+7 hours');
?>
<footer class="wps-footer">All times are GMT +07:00. The time now is <?= $eWpF($now->format('F j, Y, g:i a')) ?>.</footer>
<a href="#" class="wps-to-top" title="Back to top" aria-label="Back to top">↑</a>
