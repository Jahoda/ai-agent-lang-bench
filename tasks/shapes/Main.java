import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.util.Arrays;
import java.util.Comparator;
import java.util.List;
import java.util.stream.Collectors;

public class Main {
    interface Shape {
        String name();

        double area();
    }

    static final class Circle implements Shape {
        private final double radius;

        Circle(double radius) {
            this.radius = radius;
        }

        @Override
        public String name() {
            return "circle";
        }

        @Override
        public double area() {
            return Math.PI * radius * radius;
        }
    }

    static final class Rectangle implements Shape {
        private final double width;
        private final double height;

        Rectangle(double width, double height) {
            this.width = width;
            this.height = height;
        }

        @Override
        public String name() {
            return "rect";
        }

        @Override
        public double area() {
            return width * height;
        }
    }

    static final class Triangle implements Shape {
        private final double a;
        private final double b;
        private final double c;

        Triangle(double a, double b, double c) {
            this.a = a;
            this.b = b;
            this.c = c;
        }

        @Override
        public String name() {
            return "triangle";
        }

        @Override
        public double area() {
            double s = (a + b + c) / 2;
            return Math.sqrt(s * (s - a) * (s - b) * (s - c));
        }
    }

    static Shape parse(String line) {
        String[] parts = line.trim().split("\\s+");
        double[] n = Arrays.stream(parts).skip(1).mapToDouble(Double::parseDouble).toArray();
        return switch (parts[0]) {
            case "circle" -> new Circle(n[0]);
            case "rect" -> new Rectangle(n[0], n[1]);
            case "triangle" -> new Triangle(n[0], n[1], n[2]);
            default -> throw new IllegalArgumentException("unknown shape: " + parts[0]);
        };
    }

    public static void main(String[] args) {
        List<Shape> shapes = new BufferedReader(new InputStreamReader(System.in)).lines()
                .filter(line -> !line.isBlank())
                .map(Main::parse)
                .sorted(Comparator.comparingDouble(Shape::area).reversed())
                .collect(Collectors.toList());
        for (Shape shape : shapes) {
            System.out.printf("%s %.2f%n", shape.name(), shape.area());
        }
        System.out.printf("total %.2f%n", shapes.stream().mapToDouble(Shape::area).sum());
    }
}
