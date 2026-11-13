---
title: Variables and Data Types
xp: 10
---

## Variables

A **variable** is a named box that stores a value. In Java every variable has a **type** that says what kind of value it can hold.

```java
int age = 15;
double price = 9.99;
boolean isStudent = true;
char grade = 'A';
String name = "Sam";
```

| Type | Stores | Example |
| --- | --- | --- |
| `int` | whole numbers | `42` |
| `double` | decimal numbers | `3.14` |
| `boolean` | `true` or `false` | `true` |
| `char` | a single character in single quotes | `'A'` |
| `String` | text in double quotes | `"Hello"` |

## Using variables

```java
String name = "Sam";
int score = 10;
score = score + 5;
System.out.println(name + " has " + score + " points");
```

This prints `Sam has 15 points`. The `+` joins text and numbers together.

## Casting

Sometimes you change a value from one number type to another.

```java
double price = 9.99;
int rounded = (int) price;   // 9, the decimals are cut off
int whole = 7;
double half = whole / 2.0;   // 3.5
```

## Reading input with Scanner

```java
import java.util.Scanner;

public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        String name = in.nextLine();
        int age = in.nextInt();
        System.out.println(name + " is " + age);
    }
}
```

`nextLine()` reads a whole line of text and `nextInt()` reads a whole number. Our coding exercises read their input this way.

## Things to remember

- A variable name starts with a letter and has no spaces. Use `camelCase`, like `totalScore`.
- You must declare a type before you use a variable.
- `int` cannot store decimals. Use `double` for those.