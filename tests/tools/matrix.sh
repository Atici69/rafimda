#!/bin/bash
# 6'lı matris: PHP 8.1 / 8.2 / 8.3 × SQLite / MariaDB
cd /home/claude/rafimda
M='127.0.0.1;rafimda_test;rafimda;yerel-test-sifresi'
rm -f /tmp/m-*.txt /tmp/m-done
php -v | head -1 > /tmp/m-83-sqlite.txt; php tests/run.php >> /tmp/m-83-sqlite.txt 2>&1
php -v | head -1 > /tmp/m-83-mysql.txt; SP_TEST_MYSQL="$M" php tests/run.php >> /tmp/m-83-mysql.txt 2>&1
for v in 81 82; do
  docker run --rm -v /home/claude/rafimda:/app -w /app rafimda-php$v sh -c 'php -v | head -1; php tests/run.php' > /tmp/m-$v-sqlite.txt 2>&1
  docker run --rm --network host -e SP_TEST_MYSQL="$M" -v /home/claude/rafimda:/app -w /app rafimda-php$v sh -c 'php -v | head -1; php tests/run.php' > /tmp/m-$v-mysql.txt 2>&1
done
echo bitti > /tmp/m-done
