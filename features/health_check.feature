Feature: Health check
  In order to route requests only to pods that can answer them
  As the platform
  I want to know whether the service reaches its database

  Scenario: The service is ready
    When I send a GET request to "/api/health"
    Then the response status code should be equal to 204
    And the response should be empty

  Scenario: The business metrics are not part of the API
    When I send a GET request to "/metrics/app"
    Then the response status code should be equal to 404
