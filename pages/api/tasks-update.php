<?php

/** @var Omephy\DatastarAdapter $datastar */
$store = new \Omephy\Demo\TaskStore();
$signals = \Omephy\Demo\Signals::read($datastar);

$id = (int) ($signals['taskId'] ?? $request->input('id', 0));
$fields = [
    'title' => (string) ($signals['editTitle'] ?? $request->input('title', '')),
    'notes' => (string) ($signals['editNotes'] ?? $request->input('notes', '')),
    'status' => (string) ($signals['editStatus'] ?? $request->input('status', 'pending')),
    'priority' => (int) ($signals['editPriority'] ?? $request->input('priority', 3)),
];

if (!$request->isDatastar()) {
    try {
        $store->update($id, $fields);
    } catch (\InvalidArgumentException $ex) {
        return new \Omephy\Response('', 303, [
            'Location' => $url('/tasks/' . $id . '?' . http_build_query([
                'error' => $ex->getMessage(),
                'title' => $fields['title'],
                'notes' => $fields['notes'],
                'status' => $fields['status'],
                'priority' => $fields['priority'],
            ])),
        ]);
    }

    return new \Omephy\Response('', 303, ['Location' => $url('/tasks/' . $id . '?saved=1')]);
}

try {
    $updated = $store->update($id, $fields);
} catch (\InvalidArgumentException $ex) {
    $message = $e($ex->getMessage());

    return $datastar->sse(static function ($sse) use ($message): void {
        $sse->patchElements(
            '<div id="task-detail-errors"><p class="form-error" role="alert">' . $message . '</p></div>',
            ['selector' => '#task-detail-errors'],
        );
    });
}

if ($updated === null) {
    return $datastar->sse(static function ($sse): void {
        $sse->patchElements(
            '<div id="task-detail-errors"><p class="form-error" role="alert">Task not found.</p></div>',
            ['selector' => '#task-detail-errors'],
        );
    });
}

$detailHtml = $component('tasks/task-detail', ['task' => $updated]);

return $datastar->sse(static function ($sse) use ($detailHtml, $updated): void {
    $sse->patchElements($detailHtml, ['selector' => '#task-detail']);
    $sse->patchSignals([
        'taskId' => $updated['id'],
        'editTitle' => $updated['title'],
        'editNotes' => $updated['notes'],
        'editStatus' => $updated['status'],
        'editPriority' => $updated['priority'],
    ]);
});
