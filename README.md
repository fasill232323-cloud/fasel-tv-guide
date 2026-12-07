
## ⚠️ `i` must never change
The owner's hPanel cron line downloads `main/i` and runs it only if its SHA-256 equals
`15f5a0fbad3d51529b4bdfa75ab5d024eed11c4fcf5c0ed4b057c16753798101`. Any edit to `i` silently stops the
system on the server. Installer changes go in a NEW file name together with a new cron line from the owner.
