import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.util.List;
import java.util.Map;
import java.util.TreeMap;
import java.util.stream.Collectors;

public class Main {
    static class Employee {
        final String department;
        final double salary;
        final int age;

        Employee(String department, double salary, int age) {
            this.department = department;
            this.salary = salary;
            this.age = age;
        }
    }

    public static void main(String[] args) {
        List<String> lines = new BufferedReader(new InputStreamReader(System.in)).lines()
                .filter(line -> !line.isBlank())
                .collect(Collectors.toList());
        List<String> header = List.of(lines.get(0).split(","));
        int deptCol = header.indexOf("department");
        int salaryCol = header.indexOf("salary");
        int ageCol = header.indexOf("age");
        Map<String, List<Employee>> groups = lines.stream()
                .skip(1)
                .map(line -> line.split(","))
                .map(f -> new Employee(f[deptCol], Double.parseDouble(f[salaryCol]), Integer.parseInt(f[ageCol])))
                .collect(Collectors.groupingBy(e -> e.department, TreeMap::new, Collectors.toList()));
        groups.forEach((dept, rows) -> {
            double avg = rows.stream().mapToDouble(e -> e.salary).average().orElse(0);
            int oldest = rows.stream().mapToInt(e -> e.age).max().orElse(0);
            System.out.printf("%s %d %.2f %d%n", dept, rows.size(), avg, oldest);
        });
    }
}
