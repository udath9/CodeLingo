---
title: Operators
xp: 10
---

## Arithmetic operators

| Operator | Meaning | Example | Result |
| --- | --- | --- | --- |
| `+` | add | `7 + 2` | `9` |
| `-` | subtract | `7 - 2` | `5` |
| `*` | multiply | `7 * 2` | `14` |
| `/` | divide | `7 / 2` | `3` |
| `%` | remainder | `7 % 2` | `1` |

Look closely at `7 / 2`. When both numbers are `int`, Java gives an `int` answer and drops the decimals, so the result is `3`, not `3.5`. Use `7 / 2.0` to get `3.5`.

## The remainder operator

`%` gives what is left over after dividing. It is great for checking even and odd numbers:

```java
int n = 10;
System.out.println(n % 2);   // 0 means n is even
```

## Shortcuts

```java
int x = 5;
x += 3;   // same as x = x + 3 (now 8)
x++;      // add one (now 9)
x--;      // subtract one (now 8)
```

## Comparison operators

These give `true` or `false`.

| Operator | Meaning |
| --- | --- |
| `==` | equal to |
| `!=` | not equal to |
| `<` and `>` | less than, greater than |
| `<=` and `>=` | less than or equal, greater than or equal |

One equals sign `=` **stores** a value. Two equals signs `==` **compare** two values.

## Logical operators

```java
int age = 16;
int temp = 45;

boolean teenager = age >= 13 && age <= 19;   // both must be true
boolean extreme = temp < 0 || temp > 40;     // at least one must be true
boolean notTeenager = !teenager;             // flips true and false
```

## Things to remember

- Integer division drops the decimals.
- `%` gives the remainder.
- `&&` means and, `||` means or, `!` means not.