@echo off
php -d display_errors=0 -d log_errors=0 -d error_reporting=0 artisan boost:mcp 2>nul