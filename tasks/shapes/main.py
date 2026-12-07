import math
import sys
from abc import ABC, abstractmethod
from dataclasses import dataclass


class Shape(ABC):
    @abstractmethod
    def name(self) -> str: ...

    @abstractmethod
    def area(self) -> float: ...


@dataclass
class Circle(Shape):
    radius: float

    def name(self) -> str:
        return "circle"

    def area(self) -> float:
        return math.pi * self.radius**2


@dataclass
class Rectangle(Shape):
    width: float
    height: float

    def name(self) -> str:
        return "rect"

    def area(self) -> float:
        return self.width * self.height


@dataclass
class Triangle(Shape):
    a: float
    b: float
    c: float

    def name(self) -> str:
        return "triangle"

    def area(self) -> float:
        s = (self.a + self.b + self.c) / 2
        return math.sqrt(s * (s - self.a) * (s - self.b) * (s - self.c))


def parse(line: str) -> Shape:
    kind, *values = line.split()
    nums = [float(v) for v in values]
    match kind:
        case "circle":
            return Circle(*nums)
        case "rect":
            return Rectangle(*nums)
        case "triangle":
            return Triangle(*nums)
    raise ValueError(f"unknown shape: {kind}")


def main() -> None:
    shapes = [parse(line) for line in sys.stdin if line.strip()]
    shapes.sort(key=lambda s: s.area(), reverse=True)
    for shape in shapes:
        print(f"{shape.name()} {shape.area():.2f}")
    print(f"total {sum(s.area() for s in shapes):.2f}")


if __name__ == "__main__":
    main()
