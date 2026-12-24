#!/bin/bash
set -euo pipefail

echo "============================================"
echo "Cleaning up test data from load tests"
echo "============================================"

# Run the CleanupCustomers script with k6
LOAD_TEST_ACCESS_TOKEN="${LOAD_TEST_ACCESS_TOKEN:-$(scripts/dev_token.py)}"
export LOAD_TEST_ACCESS_TOKEN

docker run --rm \
  --network=host \
  -v "$(pwd)/tests/Load:/app" \
  -w /app \
  -e LOAD_TEST_ACCESS_TOKEN \
  k6 run scripts/cleanupCustomers.js

echo ""
echo "============================================"
echo "Test data cleanup completed!"
echo "============================================"
