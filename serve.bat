@echo off
REM Run Laravel dev server without max execution time limit
REM Use this instead of "php artisan serve" to prevent 300-second timeout
php -d max_execution_time=0 artisan serve %*
