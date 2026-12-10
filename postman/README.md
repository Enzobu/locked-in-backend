# Postman

`collection/` holds the API collection, `environments/` one environment per
target: `dev` (local stack, http://localhost:15436) and `server` (template:
set `baseUrl` to the deployed API).

No password is versioned (#87). Fill `customerPassword` (and
`registerPassword`) in the **current value** column of the environment in
Postman: current values stay on your machine and are not exported. Dev
accounts: [docs/test-accounts.md](../docs/test-accounts.md).
