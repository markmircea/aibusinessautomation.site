# Testing and feature inventory

Run the whole suite before every commit:

```
php vendor/bin/phpunit
```

`phpunit.xml` points the tests at in-memory SQLite, so `RefreshDatabase` never touches the database in `.env`.

## Regression list

Every feature ships with a test that fails if the feature breaks. Add a line here when you add one.

| Feature | Test |
| --- | --- |
| Home page renders | `tests/Feature/ExampleTest.php` |
| Contact section shows phone "+40 723 579 274" (Phone (SMS)) and "Cluj-Napoca, RO", matching Google/Bing/Clutch; no old Bucharest / +1 (248) number, in the Vue source and in the committed `public/build` | `tests/Feature/ContactDetailsTest.php` |
| Lead source: `?s=<src>` (or `utm_source`) is remembered 30 days in the first-party `lead_src` cookie, first touch wins and the latest is kept | `tests/Feature/LeadSourceTest.php`: `test_tagged_landing_is_stored_on_the_lead_and_shown_in_the_email`, `test_cookie_lasts_thirty_days`, `test_first_touch_wins_and_latest_is_kept`, `test_utm_source_is_a_fallback` |
| Lead source: stored on the contact (`source_first`, `source_last`, `landing_path`, `referrer_host`) and shown in the notification email ("Source: gbp", "Source: direct") | `tests/Feature/LeadSourceTest.php`: `test_tagged_landing_is_stored_on_the_lead_and_shown_in_the_email`, `test_lead_without_source_is_direct`, `test_untagged_visit_from_another_site_records_the_referrer_only`, `test_own_site_referrer_is_ignored` |
| Lead source: values are sanitized (lowercase, `[a-z0-9_-]`, max 40) | `tests/Feature/LeadSourceTest.php`: `test_malicious_source_is_sanitized`, `test_source_with_nothing_valid_left_is_ignored`, `test_sanitize_rules` |

## Known failing tests

The Jetstream/Fortify account tests (`AuthenticationTest`, `RegistrationTest`, `*TeamTest`, `PasswordResetTest`,
`TwoFactorAuthenticationSettingsTest` and similar, 29 tests) already fail on `main`: the site has no user accounts and
those routes are switched off (see `routes/web.php`). They are not regressions; delete or skip them when the account
features are removed for good.
