Feature: Authentication and authorization
  In order to protect the personal data of customers
  As the owner of the service
  I want each request to prove who sends it and what they may do

  Scenario Outline: A request without a token is refused
    Given I have no token
    When I send a "<method>" request to "<path>"
    Then the response status code should be equal to 401
    And the header "WWW-Authenticate" should be equal to "Bearer"

    Examples:
      | method | path                                            |
      | GET    | /api/customers                                  |
      | GET    | /api/customers/01JKX8XGHVDZ46MWYMZT94YER4        |
      | DELETE | /api/customers/01JKX8XGHVDZ46MWYMZT94YER4        |
      | GET    | /api/customer_types                             |
      | GET    | /api/customer_statuses                          |
      | DELETE | /api/customer_types/01JKX8XGHVDZ46MWYMZT94YER4   |
      | DELETE | /api/customer_statuses/01JKX8XGHVDZ46MWYMZT94YER4 |

  Scenario Outline: A user reads customers, types and statuses
    Given I have a token with the role "ROLE_USER"
    When I send a "GET" request to "<path>"
    Then the response status code should be equal to 200

    Examples:
      | path                   |
      | /api/customers         |
      | /api/customer_types    |
      | /api/customer_statuses |

  Scenario Outline: A user does not change types and statuses
    Given I have a token with the role "ROLE_USER"
    When I send a "DELETE" request to "<path>"
    Then the response status code should be equal to 403

    Examples:
      | path                                              |
      | /api/customer_types/01JKX8XGHVDZ46MWYMZT94YER4    |
      | /api/customer_statuses/01JKX8XGHVDZ46MWYMZT94YER4 |

  Scenario: Another service does not read customers
    Given I have a token with the role "ROLE_SERVICE"
    When I send a "GET" request to "/api/customers"
    Then the response status code should be equal to 403

  Scenario Outline: A public page needs no token
    Given I have no token
    When I send a "GET" request to "<path>"
    Then the response status code should be equal to <status>

    Examples:
      | path                  | status |
      | /api/health           | 204    |
      | /api/docs             | 200    |
      | /api/docs.jsonopenapi | 200    |
      | /api/graphql/graphiql | 200    |
      | /metrics/app          | 404    |
