"""Schemathesis hooks: send a type or status `value` only once.

The API refuses a `value` that another type or status has. Schemathesis sends the same examples and
boundary values to POST, PUT and PATCH, so the repeats would all get a 422. Only a repeated valid
value is changed: the first use of each value and all invalid bodies are sent as generated.

This file replaces the hooks file of the Schemathesis image, so it also installs the coverage report.
"""

import schemathesis
import tracecov

tracecov.schemathesis.install()

MAX_LENGTH = 255
COLLECTIONS = ("/api/customer_types", "/api/customer_statuses")


class UniqueValues:
    def __init__(self) -> None:
        self._sent: dict[str, set[str]] = {}

    def claim(self, collection: str, value: str) -> str:
        """Return the value, or a changed one when the collection was sent it before."""
        sent = self._sent.setdefault(collection, set())
        candidate = value
        number = 2
        while candidate in sent:
            suffix = f"-{number}"
            candidate = value[: MAX_LENGTH - len(suffix)] + suffix
            number += 1
        sent.add(candidate)
        return candidate


UNIQUE_VALUES = UniqueValues()


def has_valid_body(meta) -> bool:
    """Tell whether the body is valid; another part of the request, like a header, may not be."""
    body = next((info for place, info in meta.components.items() if place.name == "BODY"), None)
    return (body or meta.generation).mode.is_positive


@schemathesis.hook
def before_call(context, case, **kwargs) -> None:
    collection = next((path for path in COLLECTIONS if case.path.startswith(path)), None)
    if collection is None or case.meta is None or not has_valid_body(case.meta):
        return
    if isinstance(case.body, dict) and isinstance(case.body.get("value"), str):
        case.body = {**case.body, "value": UNIQUE_VALUES.claim(collection, case.body["value"])}
