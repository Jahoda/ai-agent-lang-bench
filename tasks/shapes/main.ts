import { readFileSync } from "node:fs";

interface Shape {
  readonly name: string;
  area(): number;
}

class Circle implements Shape {
  readonly name = "circle";

  constructor(private readonly radius: number) {}

  area(): number {
    return Math.PI * this.radius ** 2;
  }
}

class Rectangle implements Shape {
  readonly name = "rect";

  constructor(
    private readonly width: number,
    private readonly height: number,
  ) {}

  area(): number {
    return this.width * this.height;
  }
}

class Triangle implements Shape {
  readonly name = "triangle";

  constructor(
    private readonly a: number,
    private readonly b: number,
    private readonly c: number,
  ) {}

  area(): number {
    const s = (this.a + this.b + this.c) / 2;
    return Math.sqrt(s * (s - this.a) * (s - this.b) * (s - this.c));
  }
}

function parse(line: string): Shape {
  const [kind, ...values] = line.trim().split(/\s+/);
  const nums = values.map(Number);
  switch (kind) {
    case "circle":
      return new Circle(nums[0]);
    case "rect":
      return new Rectangle(nums[0], nums[1]);
    case "triangle":
      return new Triangle(nums[0], nums[1], nums[2]);
    default:
      throw new Error(`unknown shape: ${kind}`);
  }
}

const shapes = readFileSync(0, "utf8")
  .split("\n")
  .filter((line) => line.trim() !== "")
  .map(parse)
  .sort((a, b) => b.area() - a.area());

for (const shape of shapes) {
  console.log(`${shape.name} ${shape.area().toFixed(2)}`);
}
const total = shapes.reduce((sum, s) => sum + s.area(), 0);
console.log(`total ${total.toFixed(2)}`);
