#!/bin/bash
#
# Initialize Test Database Schema
# 
# Loads the database schema into the cloudeats-app-test database
# Run this before running tests for the first time
#

set -e

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_NAME="cloudeats-app-test"
DB_ROOT_USER="${DB_ROOT_USER:-root}"
DB_ROOT_PASS="${DB_ROOT_PASS:-mediabrain_root}"

SCHEMA_FILE="$(dirname "$0")/sql/schema.sql"

if [ ! -f "$SCHEMA_FILE" ]; then
    echo "Error: Schema file not found at $SCHEMA_FILE"
    exit 1
fi

echo "Initializing test database: $DB_NAME"
echo "Host: $DB_HOST:$DB_PORT"
echo ""

# If using Docker
if docker ps | grep -q db_mediabrain; then
    echo "Using Docker container: db_mediabrain"
    docker exec db_mediabrain mysql -u "$DB_ROOT_USER" -p"$DB_ROOT_PASS" "$DB_NAME" < "$SCHEMA_FILE"
else
    echo "Using direct MySQL connection"
    mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_ROOT_USER" -p"$DB_ROOT_PASS" "$DB_NAME" < "$SCHEMA_FILE"
fi

echo ""
echo "✓ Test database schema loaded successfully"
echo ""
echo "Next: Run composer test"
echo "  cd $(dirname "$0")"
echo "  composer test"
