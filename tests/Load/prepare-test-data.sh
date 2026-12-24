#!/bin/bash
set -euo pipefail

echo "============================================"
echo "Preparing test data for load tests"
echo "============================================"

# Run the PrepareCustomers script with k6
LOAD_TEST_ACCESS_TOKEN="${LOAD_TEST_ACCESS_TOKEN:-$(scripts/dev_token.py)}"
export LOAD_TEST_ACCESS_TOKEN

docker run --rm \
  --network=host \
  -v "$(pwd)/tests/Load:/app" \
  -w /app \
  -e LOAD_TEST_ACCESS_TOKEN \
  k6 run scripts/prepareCustomers.js

echo ""
echo "============================================"
echo "Test data preparation completed!"
echo "============================================"
