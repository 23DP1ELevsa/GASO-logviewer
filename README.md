# Log Viewer

Vienkārša PHP programma log failu apskatei, filtrēšanai un pamata statistikai.

## Ko programma dara

- Nolasa log failu no `logs/` mapes.
- Automātiski mēģina noteikt loga formātu.
- Atbalsta vairākus formātus, tai skaitā `custom_bracket`, `laravel`, `apache_error`, `nginx_error`, `java_log`, `iso8601_level`, `json_log`, `php_error`, `syslog`, `apache_access` un jauktus logus.
- Ļauj filtrēt ierakstus pēc datuma, laika, līmeņa un teksta meklēšanas.
- Parāda kopsavilkumu un statistiku par atrastajiem ierakstiem.
- Iekļauts testa logu ģenerators lieliem failiem.

## Prasības

- PHP 8.0 vai jaunāka versija
- Web serveris ar PHP, piemēram, XAMPP

## Palaišana ar XAMPP

1. Ieliec projektu `htdocs` mapē.
2. Pārliecinies, ka Apache ir palaists.
3. Atver pārlūkā:

```text
http://localhost/log-viewer/
```

## Palaišana ar PHP iebūvēto serveri

Atver termināli projekta mapē un izpildi:

```bash
php -S localhost:8000
```

Pēc tam atver:

```text
http://localhost:8000/
```

## Testa loga ģenerēšana

Var izveidot savu log failu ar šo komandu:

```bash
php generate_log.php logs/huge.log 100000 mixed
```

Komandas parametri:

- `logs/huge.log` - izvades fails
- `100000` - ierakstu skaits
- `mixed` - log formāts

Pieejamie formāti:

- `custom_bracket`
- `laravel`
- `apache_error`
- `nginx_error`
- `java_log`
- `iso8601_level`
- `json_log`
- `php_error`
- `syslog`
- `level_colon`
- `bracket_level`
- `custom_space_level`
- `apache_access`
- `unknown`
- `mixed`
- `showcase`

## Noklusējuma fails

Programma pēc noklusējuma lasa failu:

```text
logs/huge.log
```

Ja šī faila nav, vispirms to var izveidot ar `generate_log.php`.