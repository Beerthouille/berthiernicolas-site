<?php
declare(strict_types=1);

namespace QNH;

/** Session en mémoire, pour les tests. */
final class ArraySession implements Session
{
    public array $data = [];
    public int $regenerated = 0;
    public function get(string $key): mixed { return $this->data[$key] ?? null; }
    public function set(string $key, mixed $value): void { $this->data[$key] = $value; }
    public function regenerate(): void { $this->regenerated++; }
    public function destroy(): void { $this->data = []; }
    public function exists(): bool { return $this->data !== []; }
}
