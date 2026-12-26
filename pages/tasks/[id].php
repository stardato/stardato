<?php
$id = (int) ($params['id'] ?? 0);
$store = new \Omephy\Demo\TaskStore();
$task = $store->find($id);

// Progressive enhancement: plain form POST -> validate, mutate, redirect.
if ($request->method() === 'POST' && !$request->isDatastar() && $task !== null) {
    $fields = [
        'title' => (string) $request->input('title', ''),
        'notes' => (string) $request->input('notes', ''),
        'status' => (string) $request->input('status', 'pending'),
        'priority' => (int) $request->input('priority', 3),
    ];

    try {
        $store->update($id, $fields);

        return new \Omephy\Response('', 303, ['Location' => $url('/tasks/' . $id . '?saved=1')]);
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
}

if ($task === null) {
    throw new \Omephy\HttpException(404, 'Task not found.');
}

$setTitle('Task #' . $id . ' — Omephy Workspace');

$error = (string) $request->query('error', '');
$saved = $request->query('saved') !== null;

// After a failed no-JS submit, redisplay what the user typed.
if ($error !== '') {
    $task = [
        ...$task,
        'title' => (string) $request->query('title', $task['title']),
        'notes' => (string) $request->query('notes', $task['notes']),
        'status' => in_array($request->query('status'), \Omephy\Demo\TaskStore::STATUSES, true)
            ? (string) $request->query('status')
            : $task['status'],
        'priority' => max(1, min(5, (int) ($request->query('priority', $task['priority'])))),
    ];
}

$signalsJson = $e(json_encode([
    'taskId' => $task['id'],
    'editTitle' => $task['title'],
    'editNotes' => $task['notes'],
    'editStatus' => $task['status'],
    'editPriority' => $task['priority'],
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP));
?>

<div data-signals="<?= $signalsJson ?>">
    <?php if ($saved): ?>
        <p class="form-success" role="status">Changes saved.</p>
    <?php endif; ?>

    <?= $component('tasks/task-detail', ['task' => $task, 'error' => $error]) ?>
</div>
