---
title: Hello, Java!
xp: 10
---

## Welcome to Java

Java is one of the most popular programming languages in the world. It is used for Android apps, websites, games and large business systems. In this lesson you will meet your first Java program.

## What you need

- The **JDK** (Java Development Kit) lets you write, compile and run Java programs.
- Java files end with `.java`.
- A program is a list of instructions that the computer follows from top to bottom.

## Your first program

```java
public class Main {
    public static void main(String[] args) {
        System.out.println("Hello, Java!");
    }
}
```

Let us read it line by line:

1. `public class Main` creates a class called `Main`. Every Java program lives inside a class.
2. `public static void main(String[] args)` is the **main method**. Java starts running your program here.
3. `System.out.println("Hello, Java!");` prints text on the screen and then moves to a new line.

## Print or println?

```java
System.out.print("Hello, ");
System.out.println("world!");
```

`print` stays on the same line and `println` ends the line. The two lines above print `Hello, world!` on a single line.

## Things to remember

- Every statement ends with a semicolon `;`.
- Curly braces `{ }` group code together.
- Java is **case sensitive**: `Main` and `main` are different names.
- Text goes inside double quotes: `"like this"`.