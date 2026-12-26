<?php
/** @var list<array{id:int,title:string,notes:string,status:string,priority:int,created_at:string,updated_at:string}> $tasks */
$tasks = $props['tasks'] ?? [];
$q = (string) ($props['q'] ?? '');
$status = (string) ($props['status'] ?? 'all');
?>

<ul id="task-list" class="task-list">
    <?php if ($tasks === []): ?>
        <li class="task-empty">No tasks for this filter. Create the first one with the form.</li>
    <?php endif; ?>

    <?php foreach ($tasks as $task): ?>
        <?php $completed = $task['status'] === 'completed'; ?>
        <li class="task-item<?= $completed ? ' is-completed' : '' ?>" style="<?= $e($vtName('task-' . $task['id'])) ?>">
            <div class="task-main">
                <a class="task-title" href="<?= $e($url('/tasks/' . $task['id'])) ?>"><?= $e($task['title']) ?></a>
                <span class="badge badge-status-<?= $e($task['status']) ?>"><?= $completed ? 'Completed' : 'Pending' ?></span>
                <span class="badge badge-priority">Priority <?= $e(\Omephy\Demo\TaskStore::priorityLabel((int) $task['priority'])) ?> (<?= (int) $task['priority'] ?>)</span>
                <?php if ($task['notes'] !== ''): ?>
                    <p class="task-notes"><?= $e($task['notes']) ?></p>
                <?php endif; ?>
            </div>
            <form
                method="post"
                action="<?= $e($url('/tasks')) ?>"
                data-on:submit__prevent="@post('<?= $e($url('/api/tasks-toggle/' . $task['id'])) ?>')"
            >
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="id" value="<?= (int) $task['id'] ?>">
                <input type="hidden" name="q" value="<?= $e($q) ?>">
                <input type="hidden" name="status" value="<?= $e($status) ?>">
                <button class="btn" type="submit"><?= $completed ? 'Reopen' : 'Complete' ?></button>
            </form>
        </li>
    <?php endforeach; ?>
</ul>
