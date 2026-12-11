# Modo Polls

[Polska wersja](README.md)

**Polls and surveys for Modo CMS 3.x**: one question or many, percentage
results, duplicate protection, scheduling and CSV export. Everything runs
locally — no CDN, no external API and no Composer.

Repository: [ModoCMS-Plugins/plugin-modo-polls](https://github.com/ModoCMS-Plugins/plugin-modo-polls)

☕ Support: [ko-fi.com/multicolorplugins](https://ko-fi.com/multicolorplugins)

---

## 1. Installation

1. Download the repository (**Code → Download ZIP**) or clone it.
2. Copy the **contents** of the archive into `plugins/modo-polls/`:

   ```text
   plugins/
   └── modo-polls/
       ├── modo-polls.php
       ├── plugin.json
       ├── assets/
       │   ├── admin.css
       │   ├── admin.js
       │   ├── polls.css
       │   ├── polls.js
       │   └── lang/
       │       ├── pl.php
       │       └── en.php
       ├── README.md
       ├── README.en.md
       ├── CHANGELOG.md
       └── LICENSE
   ```

3. In the admin open **Plugins → Plugins** and enable **Modo Polls**.
4. Open **Plugins → Modo Polls** and create your first poll.
5. Clear the page cache (Admin → Cache) if caching is enabled.

Requirements: PHP 8.0+, Modo CMS 3.0+, SQLite 3.

---

## 2. Features

- single-question polls or multi-question surveys,
- single-choice and multiple-choice questions,
- required questions,
- results after voting, always or never,
- duplicate protection (cookie + IP or account),
- per-IP response limit,
- start/end scheduling,
- optional login requirement per poll,
- CSV results export,
- reset responses,
- the form works without JavaScript,
- follows the Modo light and dark admin themes.

---

## 3. Shortcode

```text
[modo_poll slug="my-poll"]
[modo_poll id="3"]
[modo_poll slug="my-poll" results_only="1"]
```

Template functions:

```php
<?php echo modo_poll(['slug' => 'my-poll']); ?>
<?php echo modo_poll_results(['slug' => 'my-poll']); ?>
```

---

## 4. Admin

- **Polls** — list, status, number of questions and responses,
- **Editor** — title, slug, description, type, status, results mode, dates, login,
- **Questions** — dynamic rows with options (one per line),
- **Results** — percentages, vote counts, reset and CSV,
- **Settings** — default results mode, guests, IP limit, secret.

When a poll already has responses, its questions and options are locked so the
results stay consistent. Reset the responses first, then edit the structure.

---

## 5. Data and privacy

Tables:

```text
modo_poll_sets
modo_poll_questions
modo_poll_options
modo_poll_submissions
modo_poll_votes
```

No raw IP is stored — only an HMAC of cookie/IP/account and the secret.
Deactivation removes nothing.

---

## 6. Cache

Voting uses POST, so it bypasses the full-page cache. The cache is purged after
a successful response and after admin changes.

---

## 7. Security

- signed form tokens (HMAC, 24 h),
- CSRF in the admin,
- per-IP response limit,
- no raw IPs in the database,
- validation of questions, options and poll ownership,
- prepared statements and escaped output.

---

## 8. Known limitations

- One response per poll per cookie/account; clearing cookies lets a guest vote again.
- Structure editing is disabled after the first response (by design).
- Results are text with percentage bars — no chart library.
- No weighted questions or quizzes with correct answers.

---

## Credits

- **Polling & Questionnaire Surveys** — **risingisland**, [repo](https://github.com/GetSimpleCMS-CE-plugins/plugin-Polling_Surveys). Functional inspiration only; the Modo CMS implementation was written independently and does not copy the original code.

## 9. License

MIT — see [LICENSE](LICENSE).
