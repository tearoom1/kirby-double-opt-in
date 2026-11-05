<?php

namespace TearoomOne\DoubleOptIn;

use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;

/**
 * Pending signups as one JSON file each, outside the content folder.
 * Files are named by the SHA-256 hash of the token, so a leaked folder
 * does not reveal working confirmation links.
 */
class PendingStore
{
    public function __construct(protected string $root)
    {
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * Stores the signup and returns the single-use token for the link
     */
    public function create(Signup $signup): string
    {
        $token = bin2hex(random_bytes(32));
        $this->write($this->file($token), $signup);

        return $token;
    }

    public function find(string $token): Signup|null
    {
        if ($this->isToken($token) === false) {
            return null;
        }

        $file = $this->file($token);

        if (is_file($file) === false) {
            return null;
        }

        $data = json_decode((string)F::read($file), true);

        return is_array($data) ? Signup::fromArray($data) : null;
    }

    public function update(string $token, Signup $signup): void
    {
        if ($this->isToken($token) === true) {
            $this->write($this->file($token), $signup);
        }
    }

    public function delete(string $token): void
    {
        if ($this->isToken($token) === true) {
            F::remove($this->file($token));
        }
    }

    /**
     * The newest pending signup for an email address, with its file
     *
     * @return array{0: string, 1: Signup}|null file path and signup
     */
    public function findByEmail(string $email): array|null
    {
        $email = mb_strtolower($email);
        $found = null;

        foreach ($this->files() as $file) {
            $data = json_decode((string)F::read($file), true);

            if (is_array($data) === false || mb_strtolower((string)($data['email'] ?? '')) !== $email) {
                continue;
            }

            $signup = Signup::fromArray($data);

            if ($found === null || $signup->createdAt > $found[1]->createdAt) {
                $found = [$file, $signup];
            }
        }

        return $found;
    }

    public function removeFile(string $file): void
    {
        // Only files inside the store
        if (dirname($file) === $this->root) {
            F::remove($file);
        }
    }

    public function updateFile(string $file, Signup $signup): void
    {
        if (dirname($file) === $this->root) {
            $this->write($file, $signup);
        }
    }

    /**
     * Deletes pending signups older than the given age
     *
     * @return int number of deleted entries
     */
    public function cleanup(int $maxAge, int|null $now = null): int
    {
        $now   ??= time();
        $count   = 0;

        foreach ($this->files() as $file) {
            $data    = json_decode((string)F::read($file), true);
            $created = is_array($data) ? (int)($data['createdAt'] ?? 0) : 0;

            if ($created + $maxAge < $now) {
                F::remove($file);
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return array<int, string>
     */
    public function files(): array
    {
        if (is_dir($this->root) === false) {
            return [];
        }

        return glob($this->root . '/*.json') ?: [];
    }

    protected function file(string $token): string
    {
        return $this->root . '/' . hash('sha256', $token) . '.json';
    }

    protected function isToken(string $token): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', $token) === 1;
    }

    protected function write(string $file, Signup $signup): void
    {
        $this->prepare();
        F::write($file, json_encode($signup->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @chmod($file, 0600);
    }

    public function prepare(): void
    {
        if (is_dir($this->root) === false) {
            Dir::make($this->root);
        }

        // Keep the folder away from the web server and from Git
        $guard = [
            '.htaccess'  => "Require all denied\n",
            '.gitignore' => "*\n",
        ];

        foreach ($guard as $name => $content) {
            if (is_file($this->root . '/' . $name) === false) {
                F::write($this->root . '/' . $name, $content);
            }
        }
    }
}
