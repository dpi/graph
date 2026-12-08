# Benchmarks

Every `GraphStoreInterface` operation, measured on every store by one of two suites:

- **Tally** (`bench/Tally/`, `make tally`) counts instructions, cycles and memory on the embedded stores: SQLite, with
  every way of running the SQL adapter, and LadybugDB. Their work happens in the PHP process, which Tally runs under
  Valgrind, so the counts are deterministic and checked against the numbers in each benchmark's `#[ExpectedFor]`
  attributes, on every push (the `tally` CI job).
- **PHPBench** (`bench/PhpBench/`, `make bench`) times the server stores: MariaDB and PostgreSQL with every way of
  running the SQL adapter, FalkorDB, Neo4j, YouTrackDB and Valkey. Their work happens in the server, which Tally cannot
  see.

The operations themselves are in `bench/Operations/`, which depends on neither tool. The stores are in `Stores.php`.

## Tally

`make tally` runs the suite in a container of its own (no server needed) and keeps the results in `var/tally`; pick
cases with `ARGS="--filter=PathQueryBench"`. A case fails when it is slower than its numbers allow. To take the
measured numbers, after a change that should change them, run `make tally-accept`.

The numbers depend on the CPU architecture, the PHP build and the system libraries, so the committed ones should be
CI's: download the `tally-results` artifact of a run (`gh run download <run id> -n tally-results -D var/tally`) and run
`make tally-accept`.

Each case runs on its own copy of a template database, loaded once per graph in `$BENCH_DB_DIR/tally/`. Delete that
directory after changing an adapter's schema.

## PHPBench

`make bench` runs the suite on every server store and reports from storage: `BENCH_NODES=100000` for the large graph,
`ARGS="--variant='^mariadb:'"` for some stores, `TAG=before` to name the run. `BENCH_LATENCY_MS`, in the container's
environment, adds simulated latency per SQL round trip (`Latency.php`).
