# Performance

What the guard adds to each request, with an empty application and empty resetters. Your own resetters and reporters come on top.

```text
PHP 8.2.36 NTS on Linux x86_64, opcache on, 20,000 requests per scenario

Added per request, in microseconds       median        p95        p99     budget
Guard disabled                              0.6        0.6        0.7         10
Monitoring                                  4.5        5.3       14.5         50
Monitoring, 5 resetters                     7.2        8.3       18.1         75
Monitoring, 20 resetters                   13.8       17.0       34.0        150
Monitoring and analysis (default)          23.7       32.3       55.0        150
Analysis of 200 samples                    61.2       79.4      135.0        500
```

Measured under WSL2 on a development machine, so treat the numbers as a rough size and run `composer benchmark` on your own hardware. The budgets are limits for the median that leave room for slower machines. `php benchmarks/run.php --check` fails when one is exceeded.

- Analysis is the largest part, and it grows with `monitoring.sample_size`.
- Reading RSS adds about 5 µs for each of the three readings.
- Writing a log entry for every request usually costs far more than the guard itself.
