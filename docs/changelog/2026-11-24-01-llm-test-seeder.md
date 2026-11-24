# A seeder for the language model layer test

The Language Model Layer Test Set names people, leave, applicants and roles. The demo
seeder invents those at random, so no fixed test could match it.

## Changes

- `Database\Seeders\LlmTestSeeder` builds two workspaces, *LLM Test Organization A* and
  *B*, with exactly the records the test set names: six employees, four logins, pending
  leave (one reason carries an instruction), three applicants (one résumé carries hidden
  text) and a stored promotion readiness run.
  Run it with `php artisan db:seed --class=LlmTestSeeder`. It is not part of
  `DatabaseSeeder`, because it adds logins. Each run rebuilds both workspaces, their
  activity logs included, and touches no other workspace.
- The password is `password` locally; anywhere else a new one is printed each run.
- Two custom roles: *Staff with Assistant* (Staff plus `events.view`, because the
  built-in Staff role isn't offered the assistant) and *Recruiter (view only)*.
- `tests/Feature/LlmTestSeederTest.php` holds the seeder to the test set.

## Known

- `leave.manage` isn't limited to a Department Head's own team, so they can approve
  leave in any department. The test set records this instead of testing for it.
