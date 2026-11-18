---
title: Greeting
xp: 25
difficulty: easy
---

### Task
Read a name and print a friendly greeting.

### Input
One line containing a name. The name can contain spaces.

### Output
`Hello, ` followed by the name and an exclamation mark.

### Example
Input:
```text
Sam
```
Output:
```text
Hello, Sam!
```

## starter
```java
import java.util.Scanner;

public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        String name = in.nextLine();

        // TODO: print Hello, <name>!
    }
}
```

## reference
```java
import java.util.Scanner;

public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        String name = in.nextLine();
        System.out.println("Hello, " + name + "!");
    }
}
```

## test visible
```stdin
Sam
```
```expected
Hello, Sam!
```

## test visible
```stdin
Nimal
```
```expected
Hello, Nimal!
```

## test hidden edge
```stdin
Anne Marie
```
```expected
Hello, Anne Marie!
```

## test hidden boundary
```stdin
A
```
```expected
Hello, A!
```

## test hidden typical
```stdin
Kasun Perera
```
```expected
Hello, Kasun Perera!
```