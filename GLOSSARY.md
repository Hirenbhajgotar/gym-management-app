# Gym Management

The domain of gym memberships, attendance and biometric access terminals.

## Language

**ADMS command ledger**:
The record of commands issued to biometric attendance terminals and the outcome of each delivery attempt.
_Avoid_: command queue, command pipeline

**Punch event**:
A raw verification signal received from a biometric terminal, before the system decides whether it grants access.
_Avoid_: scan, ATTLOG, biometric log

**Attendance check-in**:
The attendance record opened for a member when a verified punch event grants access; an entry punch never closes an attendance record.
_Avoid_: punch-in, attendance log

**Normal punch**:
An ADMS `ATTLOG` status of `255`, meaning an ordinary verification carrying no in/out direction; it is interpreted as a check-in unless an open check-in already exists.
_Avoid_: status 255, check-in status
