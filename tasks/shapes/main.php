<?php

declare(strict_types=1);

interface Shape
{
    public function name(): string;

    public function area(): float;
}

final readonly class Circle implements Shape
{
    public function __construct(private float $radius)
    {
    }

    public function name(): string
    {
        return 'circle';
    }

    public function area(): float
    {
        return M_PI * $this->radius ** 2;
    }
}

final readonly class Rectangle implements Shape
{
    public function __construct(private float $width, private float $height)
    {
    }

    public function name(): string
    {
        return 'rect';
    }

    public function area(): float
    {
        return $this->width * $this->height;
    }
}

final readonly class Triangle implements Shape
{
    public function __construct(private float $a, private float $b, private float $c)
    {
    }

    public function name(): string
    {
        return 'triangle';
    }

    public function area(): float
    {
        $s = ($this->a + $this->b + $this->c) / 2;

        return sqrt($s * ($s - $this->a) * ($s - $this->b) * ($s - $this->c));
    }
}

function parse(string $line): Shape
{
    $parts = preg_split('/\s+/', trim($line));
    $kind = array_shift($parts);
    $nums = array_map('floatval', $parts);

    return match ($kind) {
        'circle' => new Circle(...$nums),
        'rect' => new Rectangle(...$nums),
        'triangle' => new Triangle(...$nums),
        default => throw new InvalidArgumentException("unknown shape: $kind"),
    };
}

$shapes = array_map(parse(...), file('php://stdin', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
usort($shapes, fn (Shape $a, Shape $b): int => $b->area() <=> $a->area());

foreach ($shapes as $shape) {
    printf("%s %.2f\n", $shape->name(), $shape->area());
}
printf("total %.2f\n", array_sum(array_map(fn (Shape $s): float => $s->area(), $shapes)));
