# Supporting another platform

Every platform Dwight moderates (Telegram, and later e.g. Minecraft or the
fediverse) has **one file** in this folder, `<platform>.php`, and **one entry**
in `$ROUTED_SOCIALS` in `social-router.php`.

The split is strict:

- **The platform file describes and checks.** It says which fields a user has
  on that platform, whether a value is valid, and how it's stored. It never
  touches the database.
- **The router (the USI, Unified Social Interface) does everything else**:
  lookups, inserts, and choosing which columns may be written. Actions call
  `USI...()` functions and never a platform's file directly.

`telegram.php` is the reference: copy its structure.

## Steps

1. **Pick the platform name**: lowercase, no spaces, at most 16 characters
   (the `Platform` column is `varchar(16)`), e.g. `minecraft`. It's the key in
   `$ROUTED_SOCIALS`, what requests send as `platform`, and the value stored in
   `Platform` for Scope P sanctions ("every place on this platform").
2. **Add the columns** to `setup/dwight.sql` (see below), and write the
   `ALTER TABLE` for databases that already exist.
3. **Create `<platform>.php`** (template below).
4. **Add the entry** to `$ROUTED_SOCIALS`:
   ```php
   "minecraft"=>array(
       "name"=>"Minecraft",                    //shown to people
       "handlerFile"=>"minecraft.php",
       "namespace"=>"Dwight\\Minecraft",       //the file's namespace
       "identifierColumn"=>"MinecraftUID",     //what a user is looked up by
       "columnPrefix"=>"Minecraft"             //the file may only write columns starting with this
   )
   ```
   The router loads the file by itself: nothing to add to `index.php`.
5. **Test** every check (see the checklist).

## The identifier

Each platform has **one identifier**: one value, in one unique column, that
tells which account it is. It must **never change and never be reused** by
someone else, or a ban could follow it onto a different person.

- Usernames and handles almost never qualify (they change, and freed ones get
  taken): store them as extra fields, for searching only. Telegram: the
  identifier is `TelegramUID`, `TelegramAtUsername` is just an extra field.
- If the platform needs several values to tell an account apart (fediverse:
  user + server), the file joins them into one canonical string. The router
  still sees one value.
- Some platforms have accounts that can't be identified at all (Minecraft
  offline-mode servers without an auth plugin: anyone can use any name). Refuse
  those rather than storing something that identifies nobody.

## Places

A place is where users are: a Telegram group, a Minecraft server, a Discord
server. Platforms without places simply don't define the place functions.

## What the file must define

The file starts with `namespace Dwight\<Platform>;`, so every platform uses the
same function names without clashing:

| Function | Returns |
|---|---|
| `NormalizeSocialUID($value)` | the identifier as stored, or `NULL` if not valid |
| `UserFields()` | `[field=>["column"=>..., "required"=>TRUE/FALSE]]`: the request fields and where they go |
| `ValidateUserField($field,$value)` | the value as stored, or `NULL` if not valid |

And as needed, the checks (`TRUE`/`FALSE`): `IsSocialUID()`,
`IsSocialUsername()`, `IsSocialMessageID()`, `IsSocialPlaceID()`,
`IsSocialChatID()`, plus `NormalizeSocialUsername()` and similar.

`Social` names belong to platform files, `USI` names to the router: don't
mix them.

## Rules

- **Functions only, no classes, no SQL**, nothing printed, no top-level
  variables (the namespace keeps names apart, variables would still be global).
- **Checks take strings from requests and ints from the DB.** Convert ints to
  strings first (see `SocialValue()`), refuse anything else (arrays, `NULL`).
- **Check with a regex, not `is_numeric()`**, which also accepts `1e5`, ` 12`,
  `12.0`, `0x1A`.
- **Numeric IDs must fit their column and a PHP int.** For `bigint`, up to 18
  digits always fit; 19 digits fit only up to `9223372036854775807`. If they
  don't fit (or aren't numbers), use a `varchar` column.
- **Be strict on identifiers, lenient on usernames.** An invalid identifier is
  always a bug or an attack; refusing a real username is worse than accepting
  an odd one.
- **Normalize before storing and before comparing** (drop a leading `@`,
  lowercase what's case-insensitive), so one account is never stored twice in
  two spellings. Inserts and lookups both go through `Normalize...()`, so they
  always match.

## What the router guarantees

- `identifierColumn` and `columnPrefix` come from `$ROUTED_SOCIALS`, never from
  the platform file, and are checked to contain only letters and digits.
- A column from `UserFields()` is written only if it starts with the
  platform's `columnPrefix` **and** exists in `dwight-overseen-users`. A
  platform can't touch `UUID`, `Redacted`, `PseudoID`... even by mistake.
- No `columnPrefix` may be the start of another platform's (`Mc` and
  `McBedrock`), and `identifierColumn` must start with the platform's own
  prefix: otherwise the API refuses to start.
- The identifier is always stored through `NormalizeSocialUID()`, the same
  function lookups use, whatever `ValidateUserField()` returns for it.
- Every value is bound with a prepared statement.

This keeps platform files *out of* the database by design, but it's not a
sandbox: any PHP file the API loads could open its own connection. Only add
platform files you trust.

## Database columns

One set of columns per platform, named with its prefix. For Telegram:

| Table | Columns |
|---|---|
| `dwight-overseen-users` | `TelegramUID` (identifier, unique), `TelegramAtUsername` |
| `dwight-overseen-groups` | `TelegramID` (unique) |
| `dwight-offending-messages` | `TelegramID` (message), `TelegramChatID` |
| `dwight-admins` | `TelegramUID` (unique) |
| `dwight-bans`, `dwight-mutes`, `dwight-warns` | `TelegramExecutionXcheck` |

All of them `NULL`able: an account only has the IDs of the platform it's on.
Use the type that fits the platform (`bigint` for Telegram, `char(36)` for a
Minecraft UUID, `varchar` for a fediverse actor URI) and a `UNIQUE KEY` on the
identifier (`NULL`s don't clash with each other).

## Template

An example for Minecraft (online-mode accounts only):

```php
<?php
namespace Dwight\Minecraft;
//Minecraft: checks and normalizes Minecraft values for the USI (social-router.php).
//This file never touches the DB. See support.md.

function SocialValue($value){
    //Ints from the DB become strings, anything else that isn't a string is refused
    if(is_int($value)){
        return (string)$value;
    }
    if(is_string($value)){
        return $value;
    }
    return NULL;
}
function IsSocialUID($value){
    //A Microsoft/Mojang account UUID: version 4. Offline-mode ones are
    //version 3 (made from the name, anyone can have them): refused.
    $value=SocialValue($value);
    return $value!==NULL && preg_match('/^[0-9a-f]{8}-?[0-9a-f]{4}-?4[0-9a-f]{3}-?[89ab][0-9a-f]{3}-?[0-9a-f]{12}$/i',$value)===1;
}
function NormalizeSocialUID($value){
    //Stored lowercase, with dashes
    if(!IsSocialUID($value)){
        return NULL;
    }
    $hex=strtolower(str_replace("-","",$value));
    return substr($hex,0,8)."-".substr($hex,8,4)."-".substr($hex,12,4)."-".substr($hex,16,4)."-".substr($hex,20);
}
function IsSocialUsername($value){
    //3-16 characters: letters, digits, _ (names can change: search only)
    return is_string($value) && preg_match('/^[A-Za-z0-9_]{3,16}$/',$value)===1;
}
function UserFields(){
    return [
        "uid"=>["column"=>"MinecraftUID","required"=>TRUE],
        "username"=>["column"=>"MinecraftUsername","required"=>FALSE]
    ];
}
function ValidateUserField($field,$value){
    switch($field){
        case "uid":
            return NormalizeSocialUID($value);
        case "username":
            return IsSocialUsername($value) ? $value : NULL;
    }
    return NULL;
}
```

## Checklist

- [ ] Platform name is lowercase and at most 16 characters
- [ ] Entry in `$ROUTED_SOCIALS`, with `identifierColumn` and `columnPrefix`
- [ ] The file starts with its `namespace` and has no SQL
- [ ] Every check refuses: empty string, spaces, `0`, `-0`, leading zeros,
      `1e5`, `12.0`, arrays, `NULL`, values too long for the column
- [ ] Every check accepts: real values, and ints as read from the DB
- [ ] `NormalizeSocialUID()` gives the same result for every spelling of the
      same account
- [ ] Columns added to `setup/dwight.sql`, plus an `ALTER TABLE` for existing
      databases
- [ ] `php -l <platform>.php` passes, and `add-overseen-user` works with it
