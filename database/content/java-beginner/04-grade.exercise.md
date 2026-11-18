---
title: Grade
xp: 30
difficulty: medium
---

### Task
Read an exam mark and print the grade.

| Mark | Grade |
| --- | --- |
| 75 and above | `A` |
| 65 to 74 | `B` |
| 50 to 64 | `C` |
| below 50 | `F` |

### Input
One whole number from 0 to 100.

### Output
One letter: `A`, `B`, `C` or `F`.

### Example
Input:
```text
80
```
Output:
```text
A
```

## starter
```java
import java.util.Scanner;

public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        int mark = in.nextInt();

        // TODO: print the grade
    }
}
```

## reference
```java
import java.util.Scanner;

public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        int mark = in.nextInt();
        if (mark >= 75) {
            System.out.println("A");
        } else if (mark >= 65) {
            System.out.println("B");
        } else if (mark >= 50) {
            System.out.println("C");
        } else {
            System.out.println("F");
        }
    }
}
```

## test visible
```stdin
80
```
```expected
A
```

## test visible
```stdin
68
```
```expected
B
```

## test hidden boundary
```stdin
75
```
```expected
A
```

## test hidden boundary
```stdin
74
```
```expected
B
```

## test hidden boundary
```stdin
65
```
```expected
B
```

## test hidden boundary
```stdin
64
```
```expected
C
```

## test hidden boundary
```stdin
50
```
```expected
C
```

## test hidden boundary
```stdin
49
```
```expected
F
```