<?php

declare(strict_types=1);

namespace Survos\AgentConsoleBundle;

use Survos\A2ui\Form;

final class DecisionStore
{
    private \PDO $db;

    public function __construct(string $directory)
    {
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Cannot create local console storage.');
        }
        $this->db = new \PDO('sqlite:'.$directory.'/sessions.sqlite');
        $this->db->exec('PRAGMA busy_timeout=5000');
        $this->db->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS sessions (
                thread TEXT PRIMARY KEY, token TEXT UNIQUE NOT NULL, seen INTEGER NOT NULL DEFAULT 0
            );
            CREATE TABLE IF NOT EXISTS questions (
                id INTEGER PRIMARY KEY, token TEXT NOT NULL, surface TEXT NOT NULL, assets TEXT NOT NULL,
                expires INTEGER NOT NULL, state TEXT NOT NULL DEFAULT 'pending',
                answer TEXT, summary TEXT, decided INTEGER
            );
            CREATE UNIQUE INDEX IF NOT EXISTS pending ON questions(token) WHERE state='pending';
            SQL);
    }

    private function query(string $sql, array $values): \PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($values);

        return $statement;
    }

    public function session(string $thread): string
    {
        if ('' === trim($thread)) {
            throw new \InvalidArgumentException('A session ID is required.');
        }
        $this->query('INSERT OR IGNORE INTO sessions(thread,token) VALUES(?,?)', [$thread, bin2hex(random_bytes(24))]);

        return $this->query('SELECT token FROM sessions WHERE thread=?', [$thread])->fetchColumn();
    }

    public function seen(string $token): int|false
    {
        return $this->query('SELECT seen FROM sessions WHERE token=?', [$token])->fetchColumn();
    }

    public function touch(string $token): void
    {
        $this->query('UPDATE sessions SET seen=? WHERE token=? AND seen < ?', [time(), $token, time() - 3]);
    }

    private function expire(string $token): void
    {
        $this->query("UPDATE questions SET state='expired',decided=expires WHERE token=? AND state='pending' AND expires<=?", [$token, time()]);
    }

    /** Media comes from trusted application code, never from the surface. */
    public function enqueue(string $token, string $json, array $media = [], array $references = [], int $seconds = 600): int
    {
        $form = Form::parse($json);
        if (false === $this->seen($token) || $seconds < 1) {
            throw new \InvalidArgumentException('Invalid session or timeout.');
        }
        $assets = ['files' => [], 'choices' => [], 'references' => []];
        $add = static function (string $file, string $kind) use (&$assets): string {
            if ('reference' === $kind && str_starts_with($file, 'https://') && filter_var($file, FILTER_VALIDATE_URL)) {
                return $file;
            }
            $path = realpath($file);
            if (!$path || !is_file($path) || !is_readable($path) || filesize($path) > 25000000) {
                throw new \InvalidArgumentException('Missing or oversized review file.');
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            $type = match ($mime) {
                'image/png', 'image/jpeg', 'image/webp', 'image/gif' => 'image',
                'audio/mpeg', 'audio/ogg', 'audio/x-wav', 'audio/wav', 'audio/mp4' => 'audio',
                default => null,
            };
            if (!$type || ($type !== $kind && 'reference' !== $kind)) {
                throw new \InvalidArgumentException('Unsupported review media.');
            }
            $assets['files'][] = [$path, $mime];

            return 'file-'.array_key_last($assets['files']);
        };
        foreach ($media as $path => $options) {
            foreach ($options as $key => $items) {
                if (!isset($form->fields[$path]['options'][$key])) {
                    throw new \InvalidArgumentException('Unknown media option.');
                }
                foreach ($items as $kind => $file) {
                    $assets['choices'][$path][$key][$kind] = $add($file, $kind);
                }
            }
        }
        foreach ($references as $label => $file) {
            $assets['references'][$label] = $add($file, 'reference');
        }
        $this->expire($token);
        $stmt = $this->query('INSERT OR IGNORE INTO questions(token,surface,assets,expires) VALUES(?,?,?,?)',
            [$token, $json, json_encode($assets, JSON_THROW_ON_ERROR), time() + $seconds]);
        if (!$stmt->rowCount()) {
            throw new \RuntimeException('This session already has a pending question.');
        }

        return (int) $this->db->lastInsertId();
    }

    public function pending(string $token, int $id): ?array
    {
        $row = $this->query("SELECT * FROM questions WHERE token=? AND id=? AND state='pending' AND expires>?", [$token, $id, time()])->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function resolve(string $token, int $id, ?array $model): bool
    {
        $row = $this->pending($token, $id);
        if (!$row) {
            return false;
        }
        $form = Form::parse($row['surface']);
        $action = null;
        $answers = [];
        if (null !== $model) {
            if (array_diff_key($model, $form->fields)) {
                throw new \InvalidArgumentException('Unknown field.');
            }
            $action = $form->action($model);
            foreach ($form->fields as $path => $field) {
                $value = $model[$path];
                $answers[] = [$field['label'], is_array($value) ? implode(', ', array_map(static fn ($key) => $field['options'][$key], $value)) : $value];
            }
        }

        return 1 === $this->query("UPDATE questions SET state=?,answer=?,summary=?,decided=? WHERE token=? AND id=? AND state='pending' AND expires>?",
            [null === $model ? 'cancelled' : 'answered', json_encode($action, JSON_THROW_ON_ERROR), json_encode($answers, JSON_THROW_ON_ERROR), time(), $token, $id, time()])->rowCount();
    }

    public function wait(string $token, int $id): ?array
    {
        while (true) {
            $row = $this->query('SELECT state,answer,expires FROM questions WHERE token=? AND id=?', [$token, $id])->fetch(\PDO::FETCH_ASSOC);
            if (!$row || 'expired' === $row['state']) {
                throw new \RuntimeException('Question expired or unavailable.');
            }
            if ('pending' !== $row['state']) {
                return json_decode($row['answer'], true, 16, JSON_THROW_ON_ERROR);
            }
            if ($row['expires'] <= time()) {
                $this->expire($token);
            }
            usleep(150000);
        }
    }

    public function version(string $token): string
    {
        $this->expire($token);

        return $this->query("SELECT id || '-' || state FROM questions WHERE token=? ORDER BY id DESC LIMIT 1", [$token])->fetchColumn() ?: 'empty';
    }

    public function snapshot(string $token): array
    {
        $this->expire($token);
        $history = [];
        $question = null;
        $version = 'empty';
        foreach ($this->query('SELECT * FROM questions WHERE token=? ORDER BY id DESC LIMIT 101', [$token]) as $row) {
            if ('empty' === $version) {
                $version = $row['id'].'-'.$row['state'];
            }
            $form = Form::parse($row['surface']);
            $title = $form->lines[0] ?? 'Review';
            if ('pending' === $row['state']) {
                $assets = json_decode($row['assets'], true, 16, JSON_THROW_ON_ERROR);
                unset($assets['files']);
                $question = ['id' => $row['id'], 'title' => $title, 'notes' => array_slice($form->lines, 1), 'fields' => $form->fields, 'initial' => $form->initial, 'caption' => $form->caption] + $assets;
            } else {
                $history[] = ['title' => $title, 'state' => $row['state'], 'time' => $row['decided'], 'answers' => json_decode($row['summary'] ?? '[]', true)];
            }
        }

        return compact('version', 'history', 'question');
    }
}
