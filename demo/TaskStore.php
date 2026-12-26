<?php

declare(strict_types=1);

namespace Omephy\Demo;

// Demo-only persistence for the reference SPA (plan-build-demoSPA.md §2).
// Lives OUTSIDE core/: Omephy itself has no database, ORM or models.
// It mimics an external JSON API the pages consume like a React frontend
// would consume a REST backend. Runtime data goes to data/tasks.json
// (gitignored, seeded from demo/tasks.seed.json on first use); tests and
// the E2E server override the location with OMEPHY_DEMO_DATA.
final class TaskStore
{
    /** @var list<string> */
    public const STATUSES = ['pending', 'completed'];

    public function __construct(private readonly ?string $path = null) {}

    /**
     * @return list<array{id:int,title:string,notes:string,status:string,priority:int,created_at:string,updated_at:string}>
     */
    public function all(): array
    {
        return $this->load();
    }

    /**
     * @return array{id:int,title:string,notes:string,status:string,priority:int,created_at:string,updated_at:string}|null
     */
    public function find(int $id): ?array
    {
        foreach ($this->load() as $task) {
            if ($task['id'] === $id) {
                return $task;
            }
        }

        return null;
    }

    /**
     * @return list<array{id:int,title:string,notes:string,status:string,priority:int,created_at:string,updated_at:string}>
     */
    public function filter(string $query = '', string $status = 'all'): array
    {
        if (!in_array($status, ['all', ...self::STATUSES], true)) {
            $status = 'all';
        }

        $needle = trim($query);
        $result = [];

        foreach ($this->load() as $task) {
            if ($status !== 'all' && $task['status'] !== $status) {
                continue;
            }

            if ($needle !== ''
                && mb_stripos($task['title'], $needle) === false
                && mb_stripos($task['notes'], $needle) === false) {
                continue;
            }

            $result[] = $task;
        }

        return $result;
    }

    /**
     * @return array{total:int,pending:int,completed:int}
     */
    public function counts(): array
    {
        $counts = ['total' => 0, 'pending' => 0, 'completed' => 0];

        foreach ($this->load() as $task) {
            $counts['total']++;
            $counts[$task['status'] === 'completed' ? 'completed' : 'pending']++;
        }

        return $counts;
    }

    /**
     * @return array{id:int,title:string,notes:string,status:string,priority:int,created_at:string,updated_at:string}
     */
    public function create(string $title, string $notes = '', int $priority = 3): array
    {
        [$title, $notes, $priority] = $this->validate($title, $notes, $priority);

        $tasks = $this->load();
        $now = date('c');
        $task = [
            'id' => $tasks === [] ? 1 : max(array_column($tasks, 'id')) + 1,
            'title' => $title,
            'notes' => $notes,
            'status' => 'pending',
            'priority' => $priority,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $tasks[] = $task;
        $this->save($tasks);

        return $task;
    }

    /**
     * @param array{title?:string,notes?:string,status?:string,priority?:int|string} $fields
     * @return array{id:int,title:string,notes:string,status:string,priority:int,created_at:string,updated_at:string}|null
     */
    public function update(int $id, array $fields): ?array
    {
        $tasks = $this->load();

        foreach ($tasks as $index => $task) {
            if ($task['id'] !== $id) {
                continue;
            }

            $status = (string) ($fields['status'] ?? $task['status']);
            if (!in_array($status, self::STATUSES, true)) {
                throw new \InvalidArgumentException('Invalid task status.');
            }

            [$title, $notes, $priority] = $this->validate(
                (string) ($fields['title'] ?? $task['title']),
                (string) ($fields['notes'] ?? $task['notes']),
                (int) ($fields['priority'] ?? $task['priority']),
            );

            $tasks[$index] = [
                ...$task,
                'title' => $title,
                'notes' => $notes,
                'status' => $status,
                'priority' => $priority,
                'updated_at' => date('c'),
            ];
            $this->save($tasks);

            return $tasks[$index];
        }

        return null;
    }

    /**
     * @return array{id:int,title:string,notes:string,status:string,priority:int,created_at:string,updated_at:string}|null
     */
    public function toggle(int $id): ?array
    {
        $tasks = $this->load();

        foreach ($tasks as $index => $task) {
            if ($task['id'] !== $id) {
                continue;
            }

            $tasks[$index]['status'] = $task['status'] === 'completed' ? 'pending' : 'completed';
            $tasks[$index]['updated_at'] = date('c');
            $this->save($tasks);

            return $tasks[$index];
        }

        return null;
    }

    public static function priorityLabel(int $priority): string
    {
        return match (true) {
            $priority >= 4 => 'High',
            $priority === 3 => 'Normal',
            default => 'Low',
        };
    }

    /**
     * @return array{string,string,int}
     */
    private function validate(string $title, string $notes, int $priority): array
    {
        $title = trim($title);
        $notes = trim($notes);

        if ($title === '') {
            throw new \InvalidArgumentException('The task title is required.');
        }

        if (mb_strlen($title) > 120) {
            throw new \InvalidArgumentException('The title cannot exceed 120 characters.');
        }

        if (mb_strlen($notes) > 2000) {
            throw new \InvalidArgumentException('Notes cannot exceed 2000 characters.');
        }

        if ($priority < 1 || $priority > 5) {
            throw new \InvalidArgumentException('Priority must be between 1 and 5.');
        }

        return [$title, $notes, $priority];
    }

    private function file(): string
    {
        if ($this->path !== null && $this->path !== '') {
            return $this->path;
        }

        $fromEnv = getenv('OMEPHY_DEMO_DATA');
        if (is_string($fromEnv) && $fromEnv !== '') {
            return $fromEnv;
        }

        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'tasks.json';
    }

    /**
     * @return list<array{id:int,title:string,notes:string,status:string,priority:int,created_at:string,updated_at:string}>
     */
    private function load(): array
    {
        $file = $this->file();

        if (!is_file($file)) {
            $seeded = $this->seed();
            $this->save($seeded);

            return $seeded;
        }

        $decoded = json_decode((string) file_get_contents($file), true);

        if (!is_array($decoded)) {
            return $this->seed();
        }

        $tasks = [];
        foreach ($decoded as $row) {
            if (!is_array($row) || !isset($row['id'], $row['title'])) {
                continue;
            }

            $tasks[] = [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'notes' => (string) ($row['notes'] ?? ''),
                'status' => in_array($row['status'] ?? null, self::STATUSES, true) ? (string) $row['status'] : 'pending',
                'priority' => max(1, min(5, (int) ($row['priority'] ?? 3))),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }

        return $tasks;
    }

    /**
     * @return list<array{id:int,title:string,notes:string,status:string,priority:int,created_at:string,updated_at:string}>
     */
    private function seed(): array
    {
        $file = __DIR__ . DIRECTORY_SEPARATOR . 'tasks.seed.json';
        $decoded = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * @param list<array<string, mixed>> $tasks
     */
    private function save(array $tasks): void
    {
        $file = $this->file();
        $dir = dirname($file);

        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        file_put_contents(
            $file,
            json_encode(array_values($tasks), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n",
            LOCK_EX,
        );
    }
}
