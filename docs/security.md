# Security

This document outlines the security measures and best practices implemented in the Core Service project. Our goal is to maintain the highest standards of security to protect our data and operations from unauthorized access and vulnerabilities.

## Security Best Practices

### Code Reviews

- **Peer Review:** All code changes are subject to peer review before being merged into the main branch. This ensures that more than one set of eyes has examined the logic and security implications of the changes.

### Code Analysis and Quality Checks

Our CI/CD pipeline incorporates several automated tools to ensure code quality and detect security vulnerabilities:

- **Psalm:** Psalm is integrated into your workflows to perform static code analysis. This tool is crucial for identifying potential errors and security risks in the code without executing it. By analyzing code statically, Psalm can detect issues like type mismatches, unnecessary condition checks, and more. The configuration in your pipeline not only checks for common issues but also includes a security analysis step, which specifically looks for security vulnerabilities. This means developers need to ensure their code is not only functionally correct but also adheres to security best practices to pass the CI checks.
- **PHP Insights:** PHP Insights is another tool in your arsenal, focused on maintaining high code quality standards. It provides an instant PHP quality check, analyzing code for adherence to coding standards, architecture, complexity, and more. By integrating PHP Insights into your CI pipeline, you enforce a consistent code quality standard across the project. Developers are encouraged to write clean, maintainable, and efficient code to meet the criteria set by PHP Insights.

Both tools play a significant role in your development process:

- **Early Detection:** They help in the early detection of issues, which can significantly reduce the time and cost associated with fixing bugs in later stages of development.
- **Code Quality and Security:** By enforcing coding standards and detecting security vulnerabilities, they ensure that the codebase remains robust, secure, and easy to maintain.
- **Developer Education:** Continuous feedback from these tools educates developers about best practices in coding and security, gradually improving the overall quality of contributions.

### Dependency Management

We regularly update project dependencies to mitigate vulnerabilities in third-party packages:

- **Dependabot:** [Dependabot](https://github.com/dependabot) is a vital tool integrated into our GitHub repository to monitor the dependencies defined in `composer.json`, `Dockerfile`, and other configuration files for known vulnerabilities. When Dependabot detects a vulnerable dependency, it automatically opens a pull request to update the dependency to a secure version, and we fix it ASAP.
- **Snyk:** [Snyk](https://snyk.io/) is a leading security platform that helps ensure code security by identifying and fixing vulnerabilities in open-source dependencies and container images. It provides real-time scanning and alerts for vulnerabilities, allowing developers to address issues promptly to maintain the security of their applications. By integrating Snyk into CI/CD pipelines, teams can automate vulnerability checks and prioritize fixing warnings as soon as they arise, thereby minimizing the risk of security breaches.

### Testing

- Comprehensive **unit and integration tests** are run to ensure the security and functionality of our code.
- **End-to-end tests** verify the application's behavior from the user's perspective, ensuring that security controls are effective.
- **Load tests** are conducted to ensure the application can handle high traffic without compromising security.

### GitHub CI Security Checks

Our CI pipeline incorporates security checks to ensure the ongoing security of the application:

- **Symfony Security Check:** The Symfony security check is part of our CI pipeline, ensuring that our Symfony application does not have known vulnerabilities. This check is performed by the Symfony CLI tool, which scans the project's dependencies against the Symfony security advisories database. You can check the last execution result [here](https://github.com/VilnaCRM-Org/core-service/actions/workflows/symfony.yml?query=branch%3Amain).

## Kubernetes Baseline

- **Container:** user 33 without capabilities, read-only file system, image by digest and signed.
- **Secrets:** none in the image or in Git. The cluster opens a `SealedSecret` for one namespace.
- **Network:** plain HTTP inside the cluster, TLS at the edge. Metrics are on a port of their own. Only listed proxies may name the address of a client.
- **Logs:** query strings, referrers and e-mail addresses are taken out of the access log and the application log. A phone number in an error message is not recognised.
- **Limits:** 30 items per page, 5 mutations and 10 queries per GraphQL request.

## Authentication and Authorization

The API gateway checks the caller, and the service checks the same access token again. So a request that goes around the gateway gets nothing. The rules are in `config/packages/security.yaml`.

| Subject   | Rule                                                                                                                  |
| --------- | --------------------------------------------------------------------------------------------------------------------- |
| Token     | A JWT that user-service signed with RS256, in the header `Authorization: Bearer` or in the cookie `__Host-auth_token` |
| Checked   | Signature, issuer, audience, `exp`, `nbf` and `iat`, without a tolerance: the clocks of the nodes must agree          |
| Roles     | A token without a list of roles is refused                                                                            |
| No token  | Only `/api/health`, `/api/docs` and the page of the GraphQL IDE, which is off in production                           |
| Customers | Any user (`ROLE_USER`). The token of another service (`ROLE_SERVICE`) gets 403                                        |
| Reference | Everybody with `ROLE_USER` reads customer types and statuses. Only `ROLE_ADMIN` creates, changes or deletes them      |
| Answers   | 401 without a valid token, always with the same text; 403 without the role                                            |

Limits of this design:

- The service cannot see that a session was revoked. The gateway does; the service accepts the token until it expires. user-service and the gateway set the limit of 15 minutes; this service does not check it.
- The service relies on the gateway for the protection against cross-site requests with the cookie.
- user-service issues no `ROLE_ADMIN` yet. Until it does, nobody changes types and statuses through the API.
- A new signing key must be in `JWT_PUBLIC_KEYSET` before user-service uses it. The set can hold the old and the new key at the same time.

## Audit Log

Each change of a customer, a type or a status writes one JSON log line with the level `info` and the message `audit`. These fields are in its `context`:

| Field                     | Meaning                                                                     |
| ------------------------- | --------------------------------------------------------------------------- |
| `operation`               | `create`, `update` or `delete`                                              |
| `resource`, `resource_id` | `customer`, `customer_type` or `customer_status`, and its ULID              |
| `actor_id`                | The user of the access token, or `system` when no request caused the change |
| `tenant_id`               | The tenant of the change                                                    |

The line never says what was written, so it holds no personal data of a customer. A failed write leaves no line, and neither does a read. The service changes these records only through the entity manager; a change by SQL or by a bulk query would leave no line either. The lines live as long as the logs of the platform; they are not protected against an administrator of the cluster. `LOG_LEVEL` must be `notice` or lower, as in the chart.

## Safe Logging

The logs hold no token, password, e-mail address, name, phone number, full IP address, header or body of a request. Three layers see to this:

1. **The code.** `make logging-guard`, which runs with `make psalm` in every pull request, reads each logger call in `src/`. The message is fixed text and the context is written out at the call. Keys such as `email`, `token` or `body` are refused, and so are values that are the text of an exception, a stack trace, a dump of an object, a joined text, or a variable or property with such a name. It follows a value through the variables of one function, not further. A warning or an error needs a stable `error_code` that the [runbook](operational.md#error-codes) explains.
2. **The writer.** `JsonLogFormatter` writes an exception as its class, the code of the database and its place in the code, never its text: a broken unique index, for example, quotes the e-mail address. Only a missing setting and a refused connection to the database or to Valkey keep their text, because it says what to repair. It takes tokens, passwords, addresses, phone numbers and query strings out of every other text, shortens an IP address to `203.0.x.x`, and cuts a value to 200 characters. So the messages of Symfony and of the libraries are covered too.
3. **The access log.** Caddy writes no header at all, no query string, no part of a path that looks like an e-mail address, a phone number or a token, and only the first 16 bits of an IPv4 and 32 bits of an IPv6 address.

Every line of PHP is one JSON object with `time`, `level` (`debug`, `info`, `warn` or `error`), `service`, `env`, `message` and, where they exist, `error_code`, `request_id`, `trace_id` and `context`. The access log has the same names for the time, level, service, environment, message and request id. `LOG_ENVIRONMENT` sets `env`.

The gateway sends the `X-Request-Id`. A UUID, which the gateway makes, a ULID and 32 hex digits are kept. Every other value is replaced by a new id, so a client cannot write a name or a number into the logs with it. The gateway keeps more forms of a client, so its log can have another id for such a request; the answer holds the one of this service. Lines that belong to no request share one id for each process.

**Limits:** the patterns of the writer find what has a known form. They cannot find a name, or a password with spaces and without quotes, in a free text; the first layer keeps those out of the code. Also, a command that a person or a Job runs in the console prints an error with its text. The migration Job works on the schema, not on the rows of customers. A migration that changes rows must not put their content into an error.

## Personal Data in Messages

An event about a customer holds the id of the customer and, as `actorId`, the id of the user who made the change. It holds no e-mail address. A cache refresh by e-mail does hold the address, because it fills the entry of this address.

- **Where:** the topics of `deploy/kafka/topics.yaml`. Kafka deletes events after 7 to 8 days, dead letters after 14 to 15 days and cache refreshes after 1 to 2 days. A replay that fails writes a new dead letter, and its time starts again. A deleted customer can therefore remain in a topic for about 15 days, and for about a month when the worker was down for long or a replay failed. Every move to another topic starts the time again.
- **Error details:** Messenger adds the text and the trace of an exception to a failed message, so a dead letter can hold more than the event.
- **Who can read:** only the login of core-service and the administrators of Kafka. The platform must give no other service the right to read these topics.
- **Who can write:** only the login of core-service. The worker accepts only the two classes of messages and the six stamps that this service sends; a class of another name is never created. The content can also name an event, but only one of this service. But it believes what such a message says, also its tenant, because messages have no signature. That is enough for one tenant. Before `CORE_TENANCY_MODE=multi`, the messages need a signature.
- **On the way:** SASL with TLS. The client checks the certificate and the name of the broker.
- **Logs:** a message that cannot be read is logged with its place in the topic, never with its content.

## User Ids at the Flag Relay

With `FEATURE_FLAGS_URL` set, the relay gets the SHA-256 of the user id with every question. This is still personal data, because it always names the same user. Today the address is empty, and nothing is sent.

## Reporting Security Vulnerabilities

- Please disclose any security issues or vulnerabilities found to the maintainers privately through the [GitHub security system](https://docs.github.com/en/code-security/security-advisories/guidance-on-reporting-and-writing/privately-reporting-a-security-vulnerability) and do not disclose them publicly until they have been addressed.

## Known Vulnerabilities

See [security-blockers.md](security-blockers.md) and the open issues with the title `[SECURITY]`.

Learn more about [Performance and Optimization](performance.md).
