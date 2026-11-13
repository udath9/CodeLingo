---
title: Loops
xp: 10
---

## Why loops?

A **loop** repeats code so you do not have to write it again and again.

## The for loop

```java
for (int i = 1; i <= 5; i++) {
    System.out.println("Round " + i);
}
```

A `for` loop has three parts inside the brackets:

1. **Start:** `int i = 1` runs once at the beginning.
2. **Condition:** `i <= 5` is checked before every round. The loop stops when it is false.
3. **Step:** `i++` runs after every round.

## The while loop

Use `while` when you do not know in advance how many rounds you need.

```java
int n = 1;
while (n < 100) {
    n = n * 2;
}
System.out.println(n);   // 128
```

## The do-while loop

A `do-while` loop always runs at least once, because it checks the condition at the end.

```java
int tries = 0;
do {
    tries++;
} while (tries < 3);
```

## Adding things up

```java
int sum = 0;
for (int i = 1; i <= 10; i++) {
    sum += i;
}
System.out.println(sum);   // 55
```

## break and continue

- `break` leaves the loop immediately.
- `continue` skips to the next round.

## Things to remember

- Make sure the condition can become false, or the loop runs forever.
- Watch your start and end values. Using `<` instead of `<=` is a classic off-by-one mistake.