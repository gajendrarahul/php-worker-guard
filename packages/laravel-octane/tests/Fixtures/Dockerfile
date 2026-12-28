# "artisan octane:start" needs pcntl, which the FrankenPHP image does not include.
ARG BASE
FROM ${BASE}
RUN install-php-extensions pcntl
