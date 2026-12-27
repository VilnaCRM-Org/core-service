# Roadmap brief: fields that each tenant defines (S35.1)

**Draft for the product owner.** S35.2 to S35.4 start only after the owner has answered the questions below. Sources: [issue 400](https://github.com/VilnaCRM-Org/core-service/issues/400), FR-68, and section 3.13 of the migration strategy in bootstrap-infrastructure.

## What it is

A tenant adds its own fields to customers, for example `contract.end` as a date. Users write them, filter by them and sort by them, through REST and GraphQL. It is a product feature of about 3 to 4 weeks.

User stories:

1. As an administrator of a tenant, I define a field with a name, a type and its rules, so that my customers carry the data that my business needs.
2. As a user of a tenant, I read and write these fields with a customer, so that I need no second system.
3. As a user of a tenant, I filter and sort customers by these fields, so that I find for example the contracts that end this month.
4. As an administrator, I change or remove a definition and know what happens to the values that exist.

The types are simple values (question 3) and objects that contain them (question 4).

## What it is not

- **No part of the migration.** No phase from P0 to P5 depends on it, and nothing of it is needed to deploy core-service.
- **Not before E32 and E34.** Both are on `main` except the tenant claim (OQ-1), see below. A request to start earlier is deferred.
- No full-text search, no fields on types or statuses, no formulas, and no form builder.

## Design that is already decided

| Part              | Decision                                                                                               |
| ----------------- | ------------------------------------------------------------------------------------------------------ |
| Values            | `customers.attributes`, JSONB, with a GIN index (`jsonb_path_ops`)                                     |
| Definitions       | `field_definitions` with tenant, path, type, filterable, sortable                                      |
| Sorting           | `customer_sort_keys` with one typed value per field and btree indexes, written in the same transaction |
| Validation        | A JSON Schema built from the definitions; an unknown field is refused                                  |
| Filters           | `AttributeFilter` and `AttributeOrderFilter`; an undefined field returns `400`                         |
| Shard-ready rules | `tenant_id` in every key; `make shard-rules` and `make citus-guard` check the new tables               |

## Questions for the product owner

| #   | Question                                      | Recommendation                                                                                                         |
| --- | --------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| 1   | Is it wanted now, and before what?            | After core-service runs in production with real tenants. Before that nobody can use it                                 |
| 2   | How does a request name its tenant (OQ-1)?    | A claim in the token of user-service. **Without an answer all tenants share one list of fields, so this blocks S35.2** |
| 3   | Which types of fields?                        | Text, number, yes/no, date, and one choice from a list. No files and no links to other customers at first              |
| 4   | How deep may fields be nested?                | Two levels, for example `contract.end`. The strategy allows any depth, but each level makes forms and names harder     |
| 5   | How many fields per tenant?                   | 100 fields, 20 of them filterable, 5 sortable, and 16 KB per customer. Each sortable field adds one row per customer   |
| 6   | Who may define fields?                        | An administrator **of the tenant**. That role does not exist: `ROLE_ADMIN` is the administrator of the platform        |
| 7   | What are valid names?                         | Lower-case letters, digits and `_`, at most 40 characters per level. The name is fixed; a separate label can change    |
| 8   | What happens to customers that already exist? | Nothing is filled in. A new required field counts only for the next write of a customer                                |
| 9   | What happens when a field is deleted?         | It is hidden at once and its values are removed after 30 days, so a mistake can be undone                              |
| 10  | May a field hold personal data?               | Yes, with a mark in its definition. Logs and events never hold values of fields                                        |
| 11  | May the type of a field change?               | No. Create a new field                                                                                                 |

Questions 2 and 6 also need work in user-service.

## How to measure success

- A tenant defines a field, writes it, filters and sorts by it, without a deploy.
- With 1 million customers and 20 filterable fields, the p95 stays within the present limit of the customer list, and `EXPLAIN` shows the indexes.

## Acceptance

| Decision                                | Answer | Date |
| --------------------------------------- | ------ | ---- |
| Accepted as roadmap work, not migration |        |      |
| Answers to questions 1 to 11            |        |      |
| Planned start                           |        |      |
