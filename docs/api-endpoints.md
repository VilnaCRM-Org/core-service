# API Endpoints

This document outlines the API endpoints in the Core Service, as defined in the OpenAPI specification and implemented in the codebase.

## OpenAPI specification

You can go [here](https://github.com/VilnaCRM-Org/core-service/blob/main/.github/openapi-spec/spec.yaml), to get our OpenAPI specification as a `.yaml` file, and then use [Swagger Editor](https://editor.swagger.io/) to browse it.

If you've set up Core Service **locally**, you can check [this URL](http://localhost/api/docs) to see the same OpenAPI specification with an interactive interface.

### How to read the documentation

You will see a list of endpoints, and by clicking on them, you can see detailed information about each of them, such as description, available input, and possible responses.

You can also send a request, by clicking the `Try it out` button in the upper right corner and providing required input.

## GraphQL specification

If you've set up Core Service **locally**, you can check [this URL](http://localhost/api/graphql) to see the GraphQL specification with an interactive GraphQL playground interface.

### How to read the documentation

At the right side of the screen, you'll see a tab named `Docs`. There you'll find all the information about available Mutations and Queries.

On the left side of the screen, you'll see a place for writing queries, from it you can send the requests.

Learn more about [GraphQL Queries and Mutations](https://graphql.org/learn/queries/).

Learn more about [Developer Guide](developer-guide.md).

## Access token

Every endpoint needs an access token, except `/api/health` and `/api/docs`. Customer types and statuses can only be changed with `ROLE_ADMIN` ([Security](security.md#authentication-and-authorization)). On the local stack, print a token that is valid for one hour:

```bash
make dev-token
```

Paste it into **Authorize** on the page of the API documentation, or send it yourself:

```bash
curl --header "Authorization: Bearer $(make --silent dev-token ROLE=ROLE_USER)" http://localhost/api/customers
```

In the GraphQL IDE, add `{"Authorization": "Bearer <token>"}` under **Headers**.

## Available REST API Endpoints

### Customer Endpoints

| Method | Endpoint              | Description                 |
| ------ | --------------------- | --------------------------- |
| GET    | `/api/customers`      | Get collection of customers |
| POST   | `/api/customers`      | Create a new customer       |
| GET    | `/api/customers/{id}` | Get a specific customer     |
| PUT    | `/api/customers/{id}` | Replace a customer          |
| PATCH  | `/api/customers/{id}` | Update a customer           |
| DELETE | `/api/customers/{id}` | Delete a customer           |

### Customer Type Endpoints

| Method | Endpoint                   | Description                      |
| ------ | -------------------------- | -------------------------------- |
| GET    | `/api/customer_types`      | Get collection of customer types |
| POST   | `/api/customer_types`      | Create a new customer type       |
| GET    | `/api/customer_types/{id}` | Get a specific customer type     |
| PUT    | `/api/customer_types/{id}` | Replace a customer type          |
| PATCH  | `/api/customer_types/{id}` | Update a customer type           |
| DELETE | `/api/customer_types/{id}` | Delete a customer type           |

### Customer Status Endpoints

| Method | Endpoint                      | Description                         |
| ------ | ----------------------------- | ----------------------------------- |
| GET    | `/api/customer_statuses`      | Get collection of customer statuses |
| POST   | `/api/customer_statuses`      | Create a new customer status        |
| GET    | `/api/customer_statuses/{id}` | Get a specific customer status      |
| PUT    | `/api/customer_statuses/{id}` | Replace a customer status           |
| PATCH  | `/api/customer_statuses/{id}` | Update a customer status            |
| DELETE | `/api/customer_statuses/{id}` | Delete a customer status            |

A type or status that customers still use cannot be deleted; the API answers `409`.

In a create or update request, a text with a NUL character and an e-mail address that another customer already has are refused with `422`, also when two requests create the same address at the same time. So is a type or status `value` that another type or status already has; upper and lower case differ.

### Health Check

| Method | Endpoint      | Description                 |
| ------ | ------------- | --------------------------- |
| GET    | `/api/health` | Check service health status |

The answer is `204`, or `500` when the database does not answer. An outage of the cache or the message broker does not fail this check.

## Available GraphQL Operations

### Queries

- `customer(id: ID!)` - Get a specific customer by ID
- `customers(...)` - Get collection of customers with filtering and pagination
- `customerType(id: ID!)` - Get a specific customer type
- `customerTypes(...)` - Get collection of customer types
- `customerStatus(id: ID!)` - Get a specific customer status
- `customerStatuses(...)` - Get collection of customer statuses

### Mutations

- `createCustomer(input: CreateCustomerInput!)` - Create a new customer
- `updateCustomer(input: UpdateCustomerInput!)` - Update an existing customer
- `deleteCustomer(input: DeleteCustomerInput!)` - Delete a customer
- `createCustomerType(input: CreateCustomerTypeInput!)` - Create a new customer type
- `updateCustomerType(input: UpdateCustomerTypeInput!)` - Update an existing customer type
- `deleteCustomerType(input: DeleteCustomerTypeInput!)` - Delete a customer type
- `createCustomerStatus(input: CreateCustomerStatusInput!)` - Create a new customer status
- `updateCustomerStatus(input: UpdateCustomerStatusInput!)` - Update an existing customer status
- `deleteCustomerStatus(input: DeleteCustomerStatusInput!)` - Delete a customer status

One request may hold at most 5 mutations or 10 queries, aliases included. The service refuses a request with more.

## Pagination

- `itemsPerPage` (REST) and `first` (GraphQL) set the page size. The default and the maximum are both 30; a larger value returns 30 items. A GraphQL `last` above 30 is refused.
- `page` selects a page by number.
- `ulid[lt]`, `ulid[lte]`, `ulid[gt]`, `ulid[gte]` and `ulid[between]` page by id. This stays fast on large collections and skips no customer when new ones are added. Take the `ulid` of the last item as the next cursor:

```
GET /api/customers?order[ulid]=desc&itemsPerPage=30&ulid[lt]=01JFXK5QZ8M3W2V7N4T6R9B0CD
```

A `ulid` filter with an invalid value or operator returns `400`. The `next` and `previous` links of an empty page contain the cursor of your request. Neither page includes the item of that cursor.

Items with equal sort values are ordered by `ulid`, in the direction of the last requested order.

## Filtering and Sorting

### Date Filtering

The Core Service supports filtering customers by date fields with various operators:

- `createdAt[before]` - Filter customers created before a date
- `createdAt[after]` - Filter customers created after a date
- `createdAt[strictly_before]` - Filter customers created strictly before a date
- `createdAt[strictly_after]` - Filter customers created strictly after a date
- `updatedAt[before]` - Filter customers updated before a date
- `updatedAt[after]` - Filter customers updated after a date

### Sorting

Collections can be sorted using the `order` parameter:

```
GET /api/customers?order[createdAt]=desc
GET /api/customers?order[initials]=asc
```

## Example GraphQL Queries

### Get Customer by ID

```graphql
query {
  customer(id: "/api/customers/01HGXK...") {
    id
    initials
    email
    phone
    leadSource
    customerType {
      id
      value
    }
    customerStatus {
      id
      value
    }
  }
}
```

### Create Customer Mutation

```graphql
mutation {
  createCustomer(
    input: {
      initials: "John Doe"
      email: "john@example.com"
      phone: "+1234567890"
      leadSource: "Website"
      customerType: "/api/customer_types/01HGXK..."
      customerStatus: "/api/customer_statuses/01HGXK..."
      confirmed: true
    }
  ) {
    customer {
      id
      initials
      email
    }
  }
}
```

See [testing.md](testing.md) for detailed test scenarios.
