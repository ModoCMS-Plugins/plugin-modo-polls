# Modo Polls

[English version](README.en.md)

**Ankiety i sondy dla Modo CMS 3.x**: jedno pytanie lub wiele pytań, wyniki
procentowe, blokada wielokrotnego głosowania, harmonogram i eksport CSV.
Wszystko lokalnie — bez CDN, bez zewnętrznych API i bez Composera.

Repozytorium: [ModoCMS-Plugins/plugin-modo-polls](https://github.com/ModoCMS-Plugins/plugin-modo-polls)

☕ Wsparcie: [ko-fi.com/multicolorplugins](https://ko-fi.com/multicolorplugins)

---

## 1. Instalacja

1. Pobierz repozytorium (**Code → Download ZIP**) albo sklonuj je.
2. Skopiuj **zawartość** archiwum do `plugins/modo-polls/`:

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

3. W panelu otwórz **Wtyczki → Wtyczki** i włącz **Modo Polls**.
4. Otwórz **Wtyczki → Modo Polls** i utwórz pierwszą ankietę.
5. Wyczyść cache stron (Panel → Cache), jeśli jest włączony.

Wymagania: PHP 8.0+, Modo CMS 3.0+, SQLite 3.

---

## 2. Funkcje

- sonda z jednym pytaniem lub ankieta z wieloma pytaniami,
- pytania jednokrotnego i wielokrotnego wyboru,
- wymagane pytania,
- wyniki po odpowiedzi, zawsze lub nigdy,
- blokada wielokrotnego głosowania (cookie + IP lub konto),
- limit odpowiedzi na IP,
- harmonogram start/koniec,
- wymagane logowanie per ankieta,
- eksport wyników do CSV,
- reset odpowiedzi,
- formularz działa bez JavaScriptu,
- zgodność z jasnym i ciemnym motywem panelu.

---

## 3. Shortcode

```text
[modo_poll slug="my-poll"]
[modo_poll id="3"]
[modo_poll slug="my-poll" results_only="1"]
```

Funkcje motywu:

```php
<?php echo modo_poll(['slug' => 'my-poll']); ?>
<?php echo modo_poll_results(['slug' => 'my-poll']); ?>
```

---

## 4. Panel

- **Ankiety** — lista, status, liczba pytań i odpowiedzi,
- **Edytor** — tytuł, slug, opis, typ, status, wyniki, daty, logowanie,
- **Pytania** — dynamiczne wiersze z opcjami (jedna opcja na linię),
- **Wyniki** — procenty, liczba głosów, reset i CSV,
- **Ustawienia** — domyślny tryb wyników, goście, limit IP, sekret.

Gdy ankieta ma już odpowiedzi, struktura pytań i opcji jest zablokowana, żeby
nie zepsować wyników. Najpierw zresetuj odpowiedzi, potem edytuj pytania.

---

## 5. Dane i prywatność

Tabele:

```text
modo_poll_sets
modo_poll_questions
modo_poll_options
modo_poll_submissions
modo_poll_votes
```

Nie zapisujemy surowego IP — tylko HMAC z cookie/IP/konta i sekretu.
Dezaktywacja niczego nie usuwa.

---

## 6. Cache

Głosowanie odbywa się przez POST, więc omija pełnostronicowy cache. Po udanej
odpowiedzi i po zmianach w panelu cache jest czyszczony.

---

## 7. Bezpieczeństwo

- podpisane tokeny formularza (HMAC, 24 h),
- CSRF w panelu,
- limit odpowiedzi na IP,
- brak surowych IP w bazie,
- walidacja pytań, opcji i przynależności do ankiety,
- prepared statements i escaping.

---

## 8. Znane ograniczenia

- Jedna odpowiedź na ankietę dla danego cookie/konta; wyczyszczenie cookies
  pozwala gościowi odpowiedzieć ponownie.
- Brak edycji struktury po pierwszych odpowiedziach (celowo).
- Brak wykresów graficznych — wyniki są tekstowe z paskami procentowymi.
- Brak ważenia pytań i quizów z poprawnymi odpowiedziami.

---

## Inspiracja

- **Polling & Questionnaire Surveys** — **risingisland**, [repo](https://github.com/GetSimpleCMS-CE-plugins/plugin-Polling_Surveys). Inspiracja funkcjonalna; implementacja dla Modo CMS została napisana od zera i nie kopiuje kodu oryginału.

## 9. Licencja

MIT — szczegóły w pliku [LICENSE](LICENSE).
