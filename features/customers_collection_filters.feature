Feature: Pinned filter and cursor behaviour of the collections
  In order to change the persistence layer without changing the public contract
  As an API consumer
  I want filters, ordering and cursor links to keep their exact behaviour

  Background:
    Given I add "Accept" header equal to "application/ld+json"
    And I add "Content-Type" header equal to "application/ld+json"

  Scenario Outline: Search filters match the exact, case-sensitive value
    Given create customer with initials "Pin"
    And create customer with email "pin@example.com"
    And create customer with phone "0123456789"
    And create customer with leadSource "PinSource"
    And create customer with type value "PinType" and status value "PinStatus" and id "01JKX8XGHVDZ46MWYMZT94YER4"
    When I send a GET request to "/api/customers?<query>"
    Then the response status code should be equal to 200
    And the JSON node "totalItems" should be equal to the number <total>

    Examples:
      | query                                      | total |
      | initials=Pin                               | 1     |
      | initials=pin                               | 0     |
      | initials=Pi                                | 0     |
      | email=pin@example.com                      | 1     |
      | email=PIN@example.com                      | 0     |
      | phone=0123456789                           | 1     |
      | phone=012345678                            | 0     |
      | leadSource=PinSource                       | 1     |
      | leadSource=pinsource                       | 0     |
      | type.value=PinType                         | 1     |
      | type.value=pintype                         | 0     |
      | status.value=PinStatus                     | 1     |
      | status.value=PinStat                       | 0     |
      | type.value=PinType&status.value=PinStatus  | 1     |
      | type.value=PinType&status.value=Other      | 0     |
      | initials[]=Pin&initials[]=Missing          | 1     |
      | initials=                                  | 0     |

  Scenario Outline: Ordering compares text byte by byte and follows the requested direction
    Given create customer with type value "alpha" and status value "Zulu" and id "01JKX8XGHVDZ46MWYMZT94YER4"
    And create customer with type value "Bravo" and status value "yankee" and id "01JKX8XGHVDZ46MWYMZT94YER5"
    When I send a GET request to "/api/customers?order[<field>]=<direction>"
    Then the response status code should be equal to 200
    And the JSON node "member" should have 2 elements
    And the JSON node "member[0].ulid" should be equal to "<first>"
    And the JSON node "member[1].ulid" should be equal to "<second>"

    Examples:
      | field        | direction | first                      | second                     |
      | type.value   | asc       | 01JKX8XGHVDZ46MWYMZT94YER5 | 01JKX8XGHVDZ46MWYMZT94YER4 |
      | type.value   | desc      | 01JKX8XGHVDZ46MWYMZT94YER4 | 01JKX8XGHVDZ46MWYMZT94YER5 |
      | status.value | asc       | 01JKX8XGHVDZ46MWYMZT94YER4 | 01JKX8XGHVDZ46MWYMZT94YER5 |
      | status.value | desc      | 01JKX8XGHVDZ46MWYMZT94YER5 | 01JKX8XGHVDZ46MWYMZT94YER4 |
      | ulid         | asc       | 01JKX8XGHVDZ46MWYMZT94YER4 | 01JKX8XGHVDZ46MWYMZT94YER5 |
      | ulid         | desc      | 01JKX8XGHVDZ46MWYMZT94YER5 | 01JKX8XGHVDZ46MWYMZT94YER4 |

  Scenario Outline: Ordering by the scalar customer fields
    Given create customer with id "01JKX8XGHVDZ46MWYMZT94YER4" and email "zulu@example.com"
    And create customer with id "01JKX8XGHVDZ46MWYMZT94YER5" and email "alpha@example.com"
    When I send a GET request to "/api/customers?order[<field>]=<direction>"
    Then the response status code should be equal to 200
    And the JSON node "member[0].ulid" should be equal to "<first>"
    And the JSON node "member[1].ulid" should be equal to "<second>"

    Examples:
      | field     | direction | first                      | second                     |
      | email     | asc       | 01JKX8XGHVDZ46MWYMZT94YER5 | 01JKX8XGHVDZ46MWYMZT94YER4 |
      | email     | desc      | 01JKX8XGHVDZ46MWYMZT94YER4 | 01JKX8XGHVDZ46MWYMZT94YER5 |
      | createdAt | asc       | 01JKX8XGHVDZ46MWYMZT94YER4 | 01JKX8XGHVDZ46MWYMZT94YER5 |
      | createdAt | desc      | 01JKX8XGHVDZ46MWYMZT94YER5 | 01JKX8XGHVDZ46MWYMZT94YER4 |
      | updatedAt | asc       | 01JKX8XGHVDZ46MWYMZT94YER4 | 01JKX8XGHVDZ46MWYMZT94YER5 |
      | updatedAt | desc      | 01JKX8XGHVDZ46MWYMZT94YER5 | 01JKX8XGHVDZ46MWYMZT94YER4 |

  Scenario Outline: Date filters on <field>
    Given create customer with id "01JKX8XGHVDZ46MWYMZT94YER4"
    When I send a GET request to "/api/customers?<field>[<operator>]=<date>"
    Then the response status code should be equal to 200
    And the JSON node "totalItems" should be equal to the number <total>

    Examples:
      | field     | operator        | date                 | total |
      | createdAt | before          | 2099-12-31T23:59:59Z | 1     |
      | createdAt | strictly_before | 2099-12-31T23:59:59Z | 1     |
      | createdAt | after           | 2099-12-31T23:59:59Z | 0     |
      | createdAt | strictly_after  | 2099-12-31T23:59:59Z | 0     |
      | createdAt | before          | 2020-01-01T00:00:00Z | 0     |
      | createdAt | strictly_before | 2020-01-01T00:00:00Z | 0     |
      | createdAt | after           | 2020-01-01T00:00:00Z | 1     |
      | createdAt | strictly_after  | 2020-01-01T00:00:00Z | 1     |
      | updatedAt | before          | 2099-12-31T23:59:59Z | 1     |
      | updatedAt | strictly_before | 2099-12-31T23:59:59Z | 1     |
      | updatedAt | after           | 2099-12-31T23:59:59Z | 0     |
      | updatedAt | strictly_after  | 2099-12-31T23:59:59Z | 0     |
      | updatedAt | before          | 2020-01-01T00:00:00Z | 0     |
      | updatedAt | strictly_before | 2020-01-01T00:00:00Z | 0     |
      | updatedAt | after           | 2020-01-01T00:00:00Z | 1     |
      | updatedAt | strictly_after  | 2020-01-01T00:00:00Z | 1     |
      | createdAt | after           | not-a-date           | 1     |

  Scenario Outline: The confirmed filter
    Given create customer with confirmed true
    And create customer with confirmed true
    And create customer with confirmed false
    When I send a GET request to "/api/customers?confirmed=<value>"
    Then the response status code should be equal to 200
    And the JSON node "totalItems" should be equal to the number <total>

    Examples:
      | value | total |
      | true  | 2     |
      | 1     | 2     |
      | false | 1     |
      | 0     | 1     |
      | maybe | 3     |

  Scenario Outline: Partial search on types and statuses is case-sensitive and literal
    Given create customer type with value "Pin 50%_off"
    And create customer type with value "Pinned (vip)"
    And create customer status with value "Pin 50%_off"
    And create customer status with value "Pinned (vip)"
    When I send a GET request to "/api/<collection>?value=<value>"
    Then the response status code should be equal to 200
    And the JSON node "totalItems" should be equal to the number <total>

    Examples:
      | collection        | value | total |
      | customer_types    | Pin   | 2     |
      | customer_types    | pin   | 0     |
      | customer_types    | %25   | 1     |
      | customer_types    | _     | 1     |
      | customer_types    | (vip) | 1     |
      | customer_types    | P.n   | 0     |
      | customer_types    | %5C   | 0     |
      | customer_statuses | Pin   | 2     |
      | customer_statuses | pin   | 0     |
      | customer_statuses | %25   | 1     |
      | customer_statuses | _     | 1     |
      | customer_statuses | (vip) | 1     |

  Scenario Outline: Cursor pages, links and item identifiers are exact
    Given create customer with id "01JKX8XGHVDZ46MWYMZT94YER4"
    And create customer with id "01JKX8XGHVDZ46MWYMZT94YER5"
    And create customer with id "01JKX8XGHVDZ46MWYMZT94YER6"
    And create customer with id "01JKX8XGHVDZ46MWYMZT94YER7"
    When I send a GET request to "/api/customers?itemsPerPage=2&order[ulid]=desc&<range>"
    Then the response status code should be equal to 200
    And the JSON node "totalItems" should be equal to the number <total>
    And the JSON node "member" should have 2 elements
    And the JSON node "member[0].@id" should be equal to "/api/customers/<first>"
    And the JSON node "member[1].@id" should be equal to "/api/customers/<second>"
    And the JSON node "view.next" should be equal to "/api/customers?itemsPerPage=2&order%5Bulid%5D=desc&ulid%5Blt%5D=<second>"
    And the JSON node "view.previous" should be equal to "/api/customers?itemsPerPage=2&order%5Bulid%5D=desc&ulid%5Bgt%5D=<first>"

    Examples:
      | range                                                              | total | first                      | second                     |
      | ulid[lt]=01JKX8XGHVDZ46MWYMZT94YER7                                | 3     | 01JKX8XGHVDZ46MWYMZT94YER6 | 01JKX8XGHVDZ46MWYMZT94YER5 |
      | ulid[lte]=01JKX8XGHVDZ46MWYMZT94YER6                               | 3     | 01JKX8XGHVDZ46MWYMZT94YER6 | 01JKX8XGHVDZ46MWYMZT94YER5 |
      | ulid[gt]=01JKX8XGHVDZ46MWYMZT94YER4                                | 3     | 01JKX8XGHVDZ46MWYMZT94YER7 | 01JKX8XGHVDZ46MWYMZT94YER6 |
      | ulid[gte]=01JKX8XGHVDZ46MWYMZT94YER5                               | 3     | 01JKX8XGHVDZ46MWYMZT94YER7 | 01JKX8XGHVDZ46MWYMZT94YER6 |
      | ulid[between]=01JKX8XGHVDZ46MWYMZT94YER4..01JKX8XGHVDZ46MWYMZT94YER6 | 3   | 01JKX8XGHVDZ46MWYMZT94YER6 | 01JKX8XGHVDZ46MWYMZT94YER5 |

  Scenario: A reversed between range is empty
    Given create customer with id "01JKX8XGHVDZ46MWYMZT94YER4"
    And create customer with id "01JKX8XGHVDZ46MWYMZT94YER5"
    When I send a GET request to "/api/customers?ulid[between]=01JKX8XGHVDZ46MWYMZT94YER5..01JKX8XGHVDZ46MWYMZT94YER4"
    Then the response status code should be equal to 200
    And the JSON node "totalItems" should be equal to the number 0
