# Laravel CI 

[![Laravel CI](https://github.com/Awa91/inv-backend/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Awa91/inv-backend/actions/workflows/ci.yml)

Laravel 13 backend API for department-scoped result entry, edit locks, and scratch-card result lookups.

## Branching Strategy

- `main`: Protected production branch; requires passing CI and pull request review.
- `develop`: Integration branch for tested features.
- `feat/*`, `fix/*`, `hotfix/*`: Short-lived working branches.

## Running Tests & Coverage Locally

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --force
./vendor/bin/phpunit --coverage-clover build/clover.xml

