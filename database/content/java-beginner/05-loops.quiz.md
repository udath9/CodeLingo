---
pass: 70
---

## output
What does this code print?
```java
for (int i = 1; i <= 3; i++) {
    System.out.print(i);
}
```
answer: 123
explanation: `print` keeps everything on one line, so the numbers 1, 2 and 3 join together.

## output
What does this code print?
```java
int sum = 0;
for (int i = 1; i <= 4; i++) {
    sum += i;
}
System.out.println(sum);
```
answer: 10
explanation: 1 + 2 + 3 + 4 is 10.

## single
Which loop always runs at least once?
- [ ] for
- [ ] while
- [x] do-while
- [ ] none of them
explanation: A `do-while` loop checks its condition at the end.

## fill
Which keyword leaves a loop immediately? Type the keyword.
answer: break
explanation: `break` leaves the loop. `continue` skips to the next round.

## multi
Select the three parts inside the brackets of a for loop.
- [x] A start, like int i = 1
- [x] A condition, like i <= 5
- [x] A step, like i++
- [ ] A return type
explanation: A `for` loop has a start, a condition and a step.

## output
What does this code print?
```java
int n = 1;
while (n < 20) {
    n = n * 2;
}
System.out.println(n);
```
answer: 32
explanation: n goes 1, 2, 4, 8, 16, 32. The loop stops when n is no longer less than 20.