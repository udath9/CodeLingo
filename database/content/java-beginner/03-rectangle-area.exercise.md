---
title: Rectangle area
xp: 25
difficulty: easy
---

### Task
Read the width and the height of a rectangle and print its area.

### Input
Two whole numbers, each on its own line: the width, then the height.

### Output
One whole number: the area (width times height).

### Example
Input:
```text
3
4
```
Output:
```text
12
```

## starter
```java
import java.util.Scanner;

public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        int width = in.nextInt();
        int height = in.nextInt();

        // TODO: print the area
    }
}
```

## reference
```java
import java.util.Scanner;

public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        int width = in.nextInt();
        int height = in.nextInt();
        System.out.println(width * height);
    }
}
```

## test visible
```stdin
3
4
```
```expected
12
```

## test visible
```stdin
10
5
```
```expected
50
```

## test hidden boundary
```stdin
1
1
```
```expected
1
```

## test hidden boundary
```stdin
7
0
```
```expected
0
```

## test hidden typical
```stdin
250
400
```
```expected
100000
```