<?php
$setTitle('Tasks — Omephy Workspace');

$store = new \Omephy\Demo\TaskStore();

// Progressive enhancement: a plain (no-JS) form POST handled by this page
// itself mutates the demo store and answers with Post/Redirect/Get.
if ($request->method() === 'POST' && !$request->isDatastar()) {
    $action = (string) $request->input('action', '');

    if ($action === 'toggle') {
        $store->toggle((int) $request->input('id', 0));

        return new \Omephy\Response('', 303, [
            'Location' => $url('/tasks?' . http_build_query([
                'q' => (string) $request->input('q', ''),
                'status' => (string) $request->input('status', 'all'),
            ])),
        ]);
    }

    if ($action === 'create') {
        $title = (string) $request->input('title', '');
        $notes = (string) $request->input('notes', '');
        $priority = (int) $request->input('priority', 3);

        try {
            $store->create($title, $notes, $priority);

            return new \Omephy\Response('', 303, ['Location' => $url('/tasks')]);
        } catch (\InvalidArgumentException $ex) {
            return new \Omephy\Response('', 303, [
                'Location' => $url('/tasks?' . http_build_query([
                    'error' => $ex->getMessage(),
                    'title' => $title,
                    'notes' => $notes,
                    'priority' => $priority,
                ])),
            ]);
        }
    }
}

$q = (string) $request->query('q', '');
$filter = (string) $request->query('status', 'all');
if (!in_array($filter, ['all', 'pending', 'completed'], true)) {
    $filter = 'all';
}

$error = (string) $request->query('error', '');
$initialTitle = (string) $request->query('title', '');
$initialNotes = (string) $request->query('notes', '');
$initialPriority = max(1, min(5, (int) ($request->query('priority', 3))));

$tasks = $store->filter($q, $filter);
$counts = $store->counts();

$signalsJson = $e(json_encode([
    'q' => $q,
    'filter' => $filter,
    'taskTotal' => $counts['total'],
    'taskPending' => $counts['pending'],
    'taskCompleted' => $counts['completed'],
    'taskShown' => count($tasks),
    'newTitle' => $initialTitle,
    'newNotes' => $initialNotes,
    'newPriority' => $initialPriority,
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP));
?>

<section class="page-hero">
    <h1>Task board</h1>
    <p>Search and filter live over SSE, create tasks without reloading, and open a task to edit its notes. Without JavaScript, the filter form and submissions keep working as classic HTTP requests.</p>
</section>

<div data-signals="<?= $signalsJson ?>">
    <div class="task-toolbar card">
        <form method="get" action="<?= $e($url('/tasks')) ?>" class="task-filters">
            <input
                type="search"
                name="q"
                value="<?= $e($q) ?>"
                placeholder="Search tasks…"
                aria-label="Search tasks"
                data-bind="q"
                data-on:input__debounce.500ms="@get('<?= $e($url('/api/tasks-filter')) ?>')"
            >
            <select
                name="status"
                aria-label="Filter by status"
                data-bind="filter"
                data-on:change="@get('<?= $e($url('/api/tasks-filter')) ?>')"
            >
                <option value="all"<?= $filter === 'all' ? ' selected' : '' ?>>All</option>
                <option value="pending"<?= $filter === 'pending' ? ' selected' : '' ?>>Pending</option>
                <option value="completed"<?= $filter === 'completed' ? ' selected' : '' ?>>Completed</option>
            </select>
            <button class="btn" type="submit">Filter</button>
        </form>

        <div class="actions" role="group" aria-label="Quick filters">
            <button class="btn" type="button" data-on:click="$filter = 'all'; @get('<?= $e($url('/api/tasks-filter')) ?>')">All</button>
            <button class="btn" type="button" data-on:click="$filter = 'pending'; @get('<?= $e($url('/api/tasks-filter')) ?>')">Pending</button>
            <button class="btn" type="button" data-on:click="$filter = 'completed'; @get('<?= $e($url('/api/tasks-filter')) ?>')">Completed</button>
        </div>

        <p class="task-counts">
            Showing <strong data-text="$taskShown"></strong> of <strong data-text="$taskTotal"></strong> tasks
            · Pending: <strong data-text="$taskPending"></strong>
            · Completed: <strong data-text="$taskCompleted"></strong>
        </p>
    </div>

    <div class="card">
        <h2 class="card-heading">New task</h2>

        <div id="task-create-errors">
            <?php if ($error !== ''): ?>
                <p class="form-error" role="alert"><?= $e($error) ?></p>
            <?php endif; ?>
        </div>

        <form
            method="post"
            action="<?= $e($url('/tasks')) ?>"
            data-on:priority-change="$newPriority = evt.detail.value"
            data-on:submit__prevent="@post('<?= $e($url('/api/tasks-create')) ?>')"
        >
            <input type="hidden" name="action" value="create">

            <label class="field">
                Title
                <input type="text" name="title" value="<?= $e($initialTitle) ?>" placeholder="Task title" data-bind="newTitle">
            </label>

            <label class="field">
                Notes (optional)
                <textarea name="notes" rows="2" placeholder="Optional notes" data-bind="newNotes"><?= $e($initialNotes) ?></textarea>
            </label>

            <?= $component('tasks/priority-slider', [
                'value' => $initialPriority,
                'name' => 'priority',
                'bind' => 'newPriority',
                'label' => 'Priority (60 FPS)',
            ]) ?>

            <div class="actions">
                <button class="btn btn-primary" type="submit">Create task</button>
            </div>
        </form>
    </div>

    <?= $component('tasks/task-list', ['tasks' => $tasks, 'q' => $q, 'status' => $filter]) ?>
</div>
