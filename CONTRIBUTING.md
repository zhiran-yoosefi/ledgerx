# Contributing

Run the service with Docker Compose and install dependencies with Composer. Every accounting change must include tests proving the invariant under success, validation failure, duplicate requests and concurrent posting. Changes to posted history must use compensating entries, never updates or deletes. Run PHPUnit, PHPStan and Pint before submitting a pull request.