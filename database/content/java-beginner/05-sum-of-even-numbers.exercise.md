---
title: Sum of even numbers
xp: 25
difficulty: easy
---

### Task
Read a whole number `N` and print the sum of all the even numbers from 1 to `N`, including `N` itself if it is even.

### Input
One whole number `N` (0 or more).

### Output
One whole number: the sum.

### Example
Input:
```text
10
```
Output:
```text
30
```
Because 2 + 4 + 6 + 8 + 10 = 30.

## starter
```java
import java.util.Scanner;

public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        int n = in.nextInt();

        // TODO: add up the even numbers from 1 to n
    }
}
```

## reference
```java
import java.util.Scanner;

public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        int n = in.nextInt();
        int sum = 0;
        for (int i = 1; i <= n; i++) {
            if (i % 2 == 0) {
                sum += i;
            }
        }
        System.out.println(sum);
    }
}
```

## test visible
```stdin
10
```
```expected
30
```

## test visible
```stdin
7
```
```expected
12
```

## test hidden boundary
```stdin
1
```
```expected
0
```

## test hidden boundary
```stdin
0
```
```expected
0
```

## test hidden typical
```stdin
100
```
```expected
2550
```

## test hidden typical
```stdin
1000
```
```expected
250500
```