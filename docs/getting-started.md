# Getting started

This guide takes you from a fresh clone to a running copy of Bathys, then through one small change and the test that protects it. The steps were last run on December 16, 2026.

You need Git, PHP 8.4, Composer, Node 22 or newer, and Docker.

## 1. Install and run

1. Clone the repository and open its folder:

   ```bash
   git clone https://github.com/polarispixels/bathys.git
   cd bathys
   ```

2. Start the database. The first start also creates the two databases, `bathys` and `bathys_test`:

   ```bash
   docker compose up -d --wait
   ```

   If `docker` is not found in WSL, see [Local database](deployment.md#local-database-docker).

3. Install everything. This creates your `.env` file, sets up the tables, and builds the frontend:

   ```bash
   composer setup
   ```

4. Start the app:

   ```bash
   composer dev
   ```

5. Open http://localhost:8000.

**You see a shelf of 47 books,** and a wishlist of 18 beside it. They come from the data migrations, so every fresh copy starts with them. Choose a book to open its page. These docs are at http://localhost:8000/docs.

You do not need an API key. Without one, Bathys skips the automatic covers and summaries for new books.

## 2. Make one small change

Each book has a depth, from 0 to 5. The names of the levels live in the domain core, which is plain PHP.

1. Open [`core/Domain/Book/Depth.php`](../core/Domain/Book/Depth.php).
2. In `label()`, change `'Not yet read'` to `'Not opened yet'`. Save the file.
3. Run the core tests:

   ```bash
   php artisan test --compact --testsuite=Core
   ```

**One test fails,** and it shows both names:

```
-'Not yet read'
+'Not opened yet'
```

The test is in [`tests/Core/Domain/Book/DepthTest.php`](../tests/Core/Domain/Book/DepthTest.php). It holds the code to the names in the [spec](spec.md#depth). A level's name is product behavior, so it changes in the spec first, then in the test, then in the code.

The whole core suite, more than 300 tests, runs in well under a second once it starts. It needs no database and no Laravel. That speed is what the [hexagonal architecture](adr/0003-hexagonal-architecture.md) buys.

4. Put the file back, and run the tests again to see them pass:

   ```bash
   git checkout core/Domain/Book/Depth.php
   php artisan test --compact --testsuite=Core
   ```

## 3. Run every check

```bash
composer ci:check
```

This is what CI runs before a deploy: formatting, types, static analysis, and all the tests. It needs the database from step 1.

## Where to go next

- [`core/README.md`](../core/README.md): what is inside the core, and which classes to read first.
- [ADR-0002](adr/0002-put-portability-where-change-is-likely.md) and [ADR-0003](adr/0003-hexagonal-architecture.md): the main architectural idea.
- [Development](development.md): how a real change goes from idea to release.
