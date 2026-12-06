#!/bin/bash
#
# Run Tests Inside Docker Container
#
# This runs composer test inside the app container where database connection works
# Usage:  bash run-tests-in-docker.sh
#

set -e

PROJECT_NAME="mediabrainapp"
CONTAINER_NAME="mediabrainapp-mediabrain-app-1"

echo "================================"
echo "Running Tests in Docker Container"
echo "================================"
echo ""

# Check if container is running
if ! docker ps | grep -q "$CONTAINER_NAME"; then
    echo "❌ Error: Container $CONTAINER_NAME is not running"
    echo ""
    echo "Start it with:"
    echo "  docker-compose up -d"
    exit 1
fi

echo "✓ Container found: $CONTAINER_NAME"
echo ""

# Set test database environment inside container
echo "Setting test database configuration..."
docker exec "$CONTAINER_NAME" sh -c "cd /var/www/cloudeats.app.local && export DB_HOST=db_mediabrain DB_PORT=3306 DB_NAME=cloudeats-app-test DB_USER=cloudeats_user DB_PASS=peir_WWoops5692ls && php vendor/bin/phpunit"

exit_code=$?

echo ""
if [ $exit_code -eq 0 ]; then
    echo "✓ Tests passed!"
else
    echo "❌ Tests failed with exit code $exit_code"
fi

exit $exit_code
