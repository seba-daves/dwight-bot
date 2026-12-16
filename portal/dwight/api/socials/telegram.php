<?php
namespace Dwight\Telegram;
//Telegram: checks and normalizes Telegram values for the USI (social-router.php).
//This file never touches the DB: it says which fields Telegram has and whether
//a value is valid, and the router does every query. See support.md.

//All the checks take what arrives from a request (a string) or from the DB
//(an int). They use a regex rather than is_numeric(), which would also accept
//"1e5", " 12", "12.0"...
//64-bit IDs: up to 18 digits, so they always fit in bigint and in a PHP int.
//Telegram currently uses at most 52 bits (about 16 digits), so there's room.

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

//---- Checks ----
function IsSocialUID($value){
    //User IDs are always positive
    $value=SocialValue($value);
    return $value!==NULL && preg_match('/^[1-9][0-9]{0,17}$/',$value)===1;
}
function IsSocialUsername($value){
    //With or without the @. Normally 5-32 characters, but Fragment (collectible)
    //usernames can be 4, and some old ones break the newer rules (underscores at
    //the end or doubled): refusing a real username is worse than accepting an odd one.
    return is_string($value) && preg_match('/^@?[A-Za-z][A-Za-z0-9_]{3,31}$/',$value)===1;
}
function IsSocialMessageID($value){
    //Positive, unique only within its chat. The column is int(11): max 2147483647.
    $value=SocialValue($value);
    return $value!==NULL && preg_match('/^[1-9][0-9]{0,9}$/',$value)===1 && (int)$value<=2147483647;
}
function IsSocialPlaceID($value){
    //A place is a group: groups and supergroups are always negative
    //(supergroups look like -100xxxxxxxxxx)
    $value=SocialValue($value);
    return $value!==NULL && preg_match('/^-[1-9][0-9]{0,17}$/',$value)===1;
}
function IsSocialChatID($value){
    //Where a message was sent: a group (negative) or a private chat (positive,
    //for bans from DMs)
    $value=SocialValue($value);
    return $value!==NULL && preg_match('/^-?[1-9][0-9]{0,17}$/',$value)===1;
}

//---- Values as stored in the DB (NULL if not valid) ----
function NormalizeSocialUID($value){
    //The identifier the router looks users up by (identifierColumn)
    if(!IsSocialUID($value)){
        return NULL;
    }
    return SocialValue($value);
}
function NormalizeSocialUsername($value){
    //No @. Usernames are case-insensitive, the column's _ci collation already
    //compares them that way.
    if(!IsSocialUsername($value)){
        return NULL;
    }
    return ltrim($value,"@");
}

//---- What the router needs to add or edit a user ----
function UserFields(){
    //Request field => where it's stored. Columns must start with the platform's
    //columnPrefix in social-router.php, or the router refuses them.
    return [
        "uid"=>["column"=>"TelegramUID","required"=>TRUE],
        "username"=>["column"=>"TelegramAtUsername","required"=>FALSE]
    ];
}
function ValidateUserField($field,$value){
    //The value ready to store, or NULL if it isn't valid
    switch($field){
        case "uid":
            return NormalizeSocialUID($value);
        case "username":
            return NormalizeSocialUsername($value);
    }
    return NULL;
}
