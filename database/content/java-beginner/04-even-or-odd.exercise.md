---
title: Even or odd
xp: 25
difficulty: easy
---

### Task
Read a whole number and print `Even` if it is even, or `Odd` if it is odd.

### Input
One whole number. It can be zero or negative.

### Output
The word `Even` or the word `Odd`.

### Example
Input:
```text
7
```
Output:
```text
Odd
```

## starter
```java
import java.util.Scanner;

public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        int n = in.nextInt();

        // TODO: print Even or Odd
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
        if (n % 2 == 0) {
            System.out.println("Even");
        } else {
            System.out.println("Odd");
        }
    }
}
```

## test visible
```stdin
7
```
```expected
Odd
```

## test visible
```stdin
10
```
```expected
Even
```

## test hidden boundary
```stdin
0
```
```expected
Even
```

## test hidden edge
```stdin
-3
```
```expected
Odd
```

## test hidden edge
```stdin
-8
```
```expected
Even
```

## test hidden boundary
```stdin
1
```
```expected
Odd
```