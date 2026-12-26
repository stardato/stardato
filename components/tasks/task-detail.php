<?php
/** @var array{id:int,title:string,notes:string,status:string,priority:int,created_at:string,updated_at:string} $task */
$task = $props['task'];
$error = (string) ($props['error'] ?? '');
$completed = $task['status'] === 'completed';
?>

<div id="task-detail" class="card" style="<?= $e($vtName('task-' . $task['id'])) ?>">
    <div class="card-header">
        <h2><?= $e($task['title']) ?></h2>
        <span class="badge badge-status-<?= $e($task['status']) ?>"><?= $completed ? 'Completed' : 'Pending' ?></span>
        <span class="badge badge-priority">Priority <?= $e(\Omephy\Demo\TaskStore::priorityLabel((int) $task['priority'])) ?> (<?= (int) $task['priority'] ?>)</span>
    </div>

    <p class="task-meta">
        Created: <time datetime="<?= $e($task['created_at']) ?>"><?= $e($task['created_at']) ?></time>
        · Updated: <time datetime="<?= $e($task['updated_at']) ?>"><?= $e($task['updated_at']) ?></time>
    </p>

    <div id="task-detail-errors">
        <?php if ($error !== ''): ?>
            <p class="form-error" role="alert"><?= $e($error) ?></p>
        <?php endif; ?>
    </div>

    <form
        method="post"
        action="<?= $e($url('/tasks/' . $task['id'])) ?>"
        data-on:priority-change="$editPriority = evt.detail.value"
        data-on:submit__prevent="@post('<?= $e($url('/api/tasks-update')) ?>')"
    >
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id" value="<?= (int) $task['id'] ?>">

        <label class="field">
            Title
            <input type="text" name="title" value="<?= $e($task['title']) ?>" data-bind="editTitle">
        </label>

        <label class="field">
            Notes
            <textarea name="notes" rows="4" data-bind="editNotes"><?= $e($task['notes']) ?></textarea>
        </label>

        <label class="field">
            Status
            <select name="status" data-bind="editStatus">
                <option value="pending"<?= $completed ? '' : ' selected' ?>>Pending</option>
                <option value="completed"<?= $completed ? ' selected' : '' ?>>Completed</option>
            </select>
        </label>

        <?= $component('tasks/priority-slider', [
            'value' => (int) $task['priority'],
            'name' => 'priority',
            'bind' => 'editPriority',
            'label' => 'Priority (60 FPS)',
        ]) ?>

        <div class="actions">
            <button class="btn btn-primary" type="submit">Save changes</button>
            <a class="btn" href="<?= $e($url('/tasks')) ?>">← Back to the board</a>
        </div>
    </form>
</div>
