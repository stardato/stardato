<?php

/** @var Omephy\DatastarAdapter $datastar */
$signals = $datastar->readSignals();
$count = (int) ($signals['count'] ?? 0);
$next = $count + 1;
$time = date('H:i:s');

return $datastar->sse(static function ($sse) use ($next, $time): void {
    $sse->patchElements(
        "<div id=\"server-output\" class=\"server-box updated\">"
        . "SSE response from PHP at <strong>$time</strong> · New count: <strong>$next</strong>"
        . "</div>"
    );
    $sse->patchSignals(['count' => $next]);
});
