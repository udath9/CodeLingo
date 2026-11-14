---
pass: 70
---

## single
Which keyword checks an extra condition after an if?
- [ ] elif
- [x] else if
- [ ] elseif
- [ ] otherwise
explanation: Java uses two words: `else if`.

## output
What does this code print?
```java
int mark = 80;
if (mark >= 75) {
    System.out.println("A");
} else if (mark >= 65) {
    System.out.println("B");
} else {
    System.out.println("C");
}
```
answer: A
explanation: 80 is at least 75, so the first branch runs and the rest are skipped.

## single
How should you compare two Strings in Java?
- [ ] with ==
- [x] with .equals()
- [ ] with =
- [ ] with .same()
explanation: Use `.equals(...)` to compare the text of two Strings.

## fill
Which keyword stops Java from running on into the next case of a switch? Type the keyword.
answer: break
explanation: Without `break`, Java keeps running the next case too.

## output
What does this code print?
```java
int day = 2;
switch (day) {
    case 1:
        System.out.println("Mon");
        break;
    case 2:
        System.out.println("Tue");
        break;
    default:
        System.out.println("Other");
}
```
answer: Tue
explanation: `day` is 2, so the `case 2` branch runs and `break` ends the switch.