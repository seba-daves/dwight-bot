# Supporting another platform

Every platform Dwight moderates (Telegram, and later e.g. Discord or a
Minecraft server) gets **one file** in this folder: `socials/<platform>.php`.
It holds the helper functions the API needs to deal with that platform's data
from the database side: checking and normalizing IDs and usernames, lookups,
housekeeping. Talking to the platform itself (reading messages, applying bans)
is the bot's job, not the portal's.

`telegram.php` is the reference: copy its structure.

## Steps

1. **Pick the platform name**: lowercase, no spaces, at most 16 characters
   (the `Platform` column is `varchar(16)`), e.g. `discord`. It's the value
   stored in `Platform` for Scope P sanctions ("every place on this platform").
2. **Create `socials/<platform>.php`** (template below).
3. **Load it** in `api/index.php`, next to the Telegram one:
   ```php
   require "./socials/discord.php";         //Discord IDs and usernames: checks, lookups, housekeeping
   ```
4. **Add the columns** the platform needs (see below) to `setup/dwight.sql`,
   and write the `ALTER TABLE` for databases that already exist.
5. **Test** every check with valid and invalid values (see the checklist).

## Naming

Prefix everything with the platform name, so functions of different platforms
never clash and it's clear which one you're calling:

| What | Name | Returns |
|---|---|---|
| Platform name | `$<PLATFORM>_PLATFORM` | `"discord"` |
| Check | `Is<Platform><Thing>($value)` | `TRUE` / `FALSE` |
| Normalize for the DB | `Normalize<Platform><Thing>($value)` | the stored form, or `NULL` if invalid |
| Lookup | `Get<Thing>By<Platform><Id>($value)` | the row, or `NULL` |

Examples: `IsDiscordUID()`, `NormalizeDiscordUsername()`,
`GetOverseenUserByDiscordUID()`.

## Rules

- **Functions only, no classes**, and nothing runs when the file is loaded
  except setting `$<PLATFORM>_PLATFORM`. The file must not print anything.
- **Checks take strings from requests and ints from the DB.** Convert ints to
  strings first (see `TelegramValue()`), refuse anything else (arrays, NULL).
- **Check with a regex, not `is_numeric()`**, which also accepts `1e5`, ` 12`,
  `12.0`, `0x1A`.
- **Numeric IDs must fit their column and a PHP int.** For `bigint`, up to 18
  digits always fit; 19 digits fit only up to `9223372036854775807` (see the
  template). If the platform's IDs don't fit (or aren't numbers at all), use a
  `varchar` column instead and check the format.
- **Be strict on IDs, lenient on usernames.** An invalid ID is always a bug or
  an attack; usernames change rules over time, and refusing a real one is worse
  than accepting an odd one.
- **Normalize before saving and before comparing**, so the same account is
  never stored twice in two spellings (e.g. drop a leading `@`).
- **Queries**: prepared statements only, through
  `require "./incls/incls.dbh.php";` like everywhere else.
- **Never return internal `ID`s to the outside**: lookups may use them
  internally, but what goes into JSON is the `UUID`.

## Database columns

Each table has one column per platform for that platform's IDs, named after
the platform. For Telegram they are:

| Table | Columns |
|---|---|
| `dwight-overseen-users` | `TelegramUID` (unique), `TelegramAtUsername` |
| `dwight-overseen-groups` | `TelegramID` (unique) |
| `dwight-offending-messages` | `TelegramID` (message), `TelegramChatID` |
| `dwight-admins` | `TelegramUID` (unique) |
| `dwight-bans`, `dwight-mutes`, `dwight-warns` | `TelegramExecutionXcheck` |

A new platform adds the same set, e.g. `DiscordUID`, `DiscordAtUsername`,
`DiscordID`, `DiscordChatID`, `DiscordExecutionXcheck`. All ID columns are
`NULL`able: an account or group only has the IDs of the platforms it's on.
Unique IDs get a `UNIQUE KEY` (`NULL`s don't clash with each other).

## Template

An example for Discord (check its current ID and username rules before using it):

```php
<?php
//Discord: everything Dwight needs to handle Discord data on the DB side
//(checking and normalizing IDs and usernames, lookups, housekeeping).
//Included by api/index.php. One file per supported platform in socials/.

$DISCORD_PLATFORM="discord";   //value of the `Platform` column for Scope P sanctions

function DiscordValue($value){
    //Ints from the DB become strings, anything else that isn't a string is refused
    if(is_int($value)){
        return (string)$value;
    }
    if(is_string($value)){
        return $value;
    }
    return NULL;
}
function IsDiscordUID($value){
    //Describe the format and where it comes from. Discord IDs ("snowflakes") are
    //positive and up to 19 digits: the 19-digit ones must still fit in bigint.
    $value=DiscordValue($value);
    return $value!==NULL && preg_match('/^[1-9][0-9]{0,18}$/',$value)===1
        && (strlen($value)<19 || strcmp($value,"9223372036854775807")<=0);
}
function IsDiscordUsername($value){
    //2-32 characters: lowercase letters, digits, _ and .
    return is_string($value) && preg_match('/^[A-Za-z0-9_.]{2,32}$/',$value)===1;
}
function NormalizeDiscordUsername($value){
    //The username as stored in the DB. NULL if not valid.
    if(!IsDiscordUsername($value)){
        return NULL;
    }
    return strtolower($value);
}
```

## Checklist

- [ ] Platform name is lowercase and at most 16 characters
- [ ] File loaded in `api/index.php`
- [ ] Every check refuses: empty string, spaces, `0`, `-0`, leading zeros,
      `1e5`, `12.0`, arrays, `NULL`, values too long for the column
- [ ] Every check accepts: real values, and ints as read from the DB
- [ ] Columns added to `setup/dwight.sql`, plus an `ALTER TABLE` for existing
      databases
- [ ] `php -l socials/<platform>.php` passes
