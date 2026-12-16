<?php
namespace Dwight\Telegram;
//Telegram: everything Dwight needs to handle Telegram data on the DB side
//(checking and normalizing IDs and usernames, lookups, housekeeping).
//Included by api/index.php. One file per supported platform in socials/.

$TELEGRAM_PLATFORM="telegram";   //value of the `Platform` column for Scope P sanctions

//All the checks take what arrives from a request (a string) or from the DB
//(an int). They use a regex rather than is_numeric(), which would also accept
//"1e5", " 12", "12.0"...
//64-bit IDs: up to 18 digits, so they always fit in bigint and in a PHP int.
//Telegram currently uses at most 52 bits (about 16 digits), so there's room.

function TelegramValue($value){
    //Ints from the DB become strings, anything else that isn't a string is refused
    if(is_int($value)){
        return (string)$value;
    }
    if(is_string($value)){
        return $value;
    }
    return NULL;
}
function IsTelegramMessageID($value){
    //Positive, unique only within its chat. The column is int(11): max 2147483647.
    $value=TelegramValue($value);
    return $value!==NULL && preg_match('/^[1-9][0-9]{0,9}$/',$value) && (int)$value<=2147483647;
}
function IsTelegramChatID($value){
    //Negative for groups/supergroups/channels, positive for private chats (bans from DMs)
    $value=TelegramValue($value);
    return $value!==NULL && preg_match('/^-?[1-9][0-9]{0,17}$/',$value)===1;
}
function IsTelegramGroupID($value){
    //Groups and supergroups are always negative (supergroups look like -100xxxxxxxxxx)
    $value=TelegramValue($value);
    return $value!==NULL && preg_match('/^-[1-9][0-9]{0,17}$/',$value)===1;
}
function IsTelegramUID($value){
    //User IDs are always positive
    $value=TelegramValue($value);
    return $value!==NULL && preg_match('/^[1-9][0-9]{0,17}$/',$value)===1;
}
function IsTelegramUsername($value){
    //With or without the @. Normally 5-32 characters, but Fragment (collectible)
    //usernames can be 4, and some old ones break the newer rules (underscores at
    //the end or doubled): refusing a real username is worse than accepting an odd one.
    return is_string($value) && preg_match('/^@?[A-Za-z][A-Za-z0-9_]{3,31}$/',$value)===1;
}
function NormalizeTelegramUsername($value){
    //The username as stored in the DB: no @. Usernames are case-insensitive, the
    //column's _ci collation already compares them that way. NULL if not valid.
    if(!IsTelegramUsername($value)){
        return NULL;
    }
    return ltrim($value,"@");
}
