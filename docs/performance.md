# Performance

What the guard adds to each request, with an empty application and empty resetters. Your own resetters and reporters come on top.

```text
PHP 8.2.36 NTS on Linux x86_64, opcache on, 20,000 requests per scenario

Added per request, in microseconds       median        p95        p99     budget
Guard disabled                              0.8        0.8        0.9         10
Monitoring                                  5.8        6.6       17.3         50
Monitoring, 5 resetters                     9.5       11.1       27.2         75
Monitoring, 20 resetters                   18.7       23.4       49.2        150
Monitoring and analysis (default)          26.0       37.7       76.9        150
Analysis of 200 samples                    78.2      104.7      182.1        500
```

Measured under WSL2 on a development machine, so treat the numbers as a rough size and run `composer benchmark` on your own hardware. The budgets are limits for the median that leave room for slower machines. `php benchmarks/run.php --check` fails when one is exceeded.

- Analysis is the largest part, and it grows with `monitoring.sample_size`.
- Reading RSS adds about 5 µs for each of the three readings.
- Writing a log entry for every request usually costs far more than the guard itself.
