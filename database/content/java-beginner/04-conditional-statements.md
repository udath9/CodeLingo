---
title: Making Decisions
xp: 10
---

## if and else

An `if` statement runs code only when a condition is `true`.

```java
int score = 72;

if (score >= 50) {
    System.out.println("Pass");
} else {
    System.out.println("Fail");
}
```

## else if

Use `else if` to check several conditions in order. Java runs the first one that is true and skips the rest.

```java
int mark = 80;

if (mark >= 75) {
    System.out.println("A");
} else if (mark >= 65) {
    System.out.println("B");
} else if (mark >= 50) {
    System.out.println("C");
} else {
    System.out.println("F");
}
```

## switch

A `switch` picks one path based on a value.

```java
int day = 3;

switch (day) {
    case 1:
        System.out.println("Monday");
        break;
    case 2:
        System.out.println("Tuesday");
        break;
    default:
        System.out.println("Another day");
}
```

The `break` stops Java from running on into the next case.

## Comparing text

Never compare Strings with `==`. Use `.equals(...)` instead:

```java
String answer = "yes";
if (answer.equals("yes")) {
    System.out.println("Great!");
}
```

## Things to remember

- Put the condition in round brackets `( )` and the code in curly braces `{ }`.
- Order matters in an `else if` chain. Check the most specific condition first.
- `=` stores a value, `==` compares two numbers.