import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.util.ArrayDeque;
import java.util.Arrays;
import java.util.Deque;
import java.util.List;
import java.util.stream.Collectors;

public class Main {
    private static final int[][] DIRECTIONS = {{1, 0}, {-1, 0}, {0, 1}, {0, -1}};

    static int shortestPath(List<String> grid) {
        int rows = grid.size();
        int[][] dist = new int[rows][];
        Deque<int[]> queue = new ArrayDeque<>();
        for (int r = 0; r < rows; r++) {
            dist[r] = new int[grid.get(r).length()];
            Arrays.fill(dist[r], -1);
            int c = grid.get(r).indexOf('S');
            if (c >= 0) {
                dist[r][c] = 0;
                queue.add(new int[] {r, c});
            }
        }
        while (!queue.isEmpty()) {
            int[] p = queue.poll();
            int r = p[0], c = p[1];
            if (grid.get(r).charAt(c) == 'E') {
                return dist[r][c];
            }
            for (int[] d : DIRECTIONS) {
                int nr = r + d[0], nc = c + d[1];
                if (nr < 0 || nr >= rows || nc < 0 || nc >= grid.get(nr).length()) {
                    continue;
                }
                if (grid.get(nr).charAt(nc) != '#' && dist[nr][nc] == -1) {
                    dist[nr][nc] = dist[r][c] + 1;
                    queue.add(new int[] {nr, nc});
                }
            }
        }
        return -1;
    }

    public static void main(String[] args) {
        List<String> grid = new BufferedReader(new InputStreamReader(System.in)).lines()
                .map(String::trim)
                .filter(line -> !line.isEmpty())
                .collect(Collectors.toList());
        System.out.println(shortestPath(grid));
    }
}
