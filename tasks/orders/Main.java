import com.fasterxml.jackson.databind.ObjectMapper;
import java.io.IOException;
import java.util.Comparator;
import java.util.HashMap;
import java.util.List;
import java.util.Map;

public class Main {
    public static class Item {
        public String sku;
        public int qty;
        public double price;
    }

    public static class Order {
        public int id;
        public String customer;
        public List<Item> items;
    }

    static class Summary {
        final String customer;
        int orders;
        double total;

        Summary(String customer) {
            this.customer = customer;
        }
    }

    public static void main(String[] args) throws IOException {
        Order[] orders = new ObjectMapper().readValue(System.in, Order[].class);
        Map<String, Summary> summaries = new HashMap<>();
        for (Order order : orders) {
            Summary summary = summaries.computeIfAbsent(order.customer, Summary::new);
            summary.orders++;
            for (Item item : order.items) {
                summary.total += item.qty * item.price;
            }
        }
        summaries.values().stream()
                .sorted(Comparator.comparingDouble((Summary s) -> -s.total)
                        .thenComparing(s -> s.customer))
                .forEach(s -> System.out.printf("%s %d %.2f%n", s.customer, s.orders, s.total));
    }
}
