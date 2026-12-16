<?php
//Unified Social Interface (USI): the list of supported platforms, and the
//functions that work the same way for all of them. Platform files only check
//and normalize their own values; every query on shared tables is done here.
//How to add a platform: support.md

$ROUTED_SOCIALS=array(
    "telegram"=>array(
        "name"=>"Telegram",
        "handlerFile"=>"telegram.php",
        "namespace"=>"Dwight\\Telegram",
        "identifierColumn"=>"TelegramUID",      //in dwight-overseen-users: what a user is looked up by
        "columnPrefix"=>"Telegram"              //the platform may only write columns starting with this
    )
);

//Only the files listed above are loaded: a file dropped into socials/ does
//nothing until someone adds it here. Keep it that way (never load the whole
//folder): a platform file is code that runs on every request, login included.
foreach($ROUTED_SOCIALS as $platform=>$social){
    //A typo in a column name must fail here, not end up in a query
    if(!preg_match('/^[A-Za-z0-9]+$/',$social['identifierColumn']) || !preg_match('/^[A-Za-z0-9]+$/',$social['columnPrefix'])){
        throw new Exception("Invalid identifierColumn or columnPrefix for ".$platform);
    }
    //The identifier is one of the platform's own columns
    if(strpos($social['identifierColumn'],$social['columnPrefix'])!==0){
        throw new Exception("The identifierColumn of ".$platform." must start with its columnPrefix");
    }
    //No prefix may be the start of another one ("Mc" and "McBedrock"): the
    //first platform could otherwise write the second one's columns
    foreach($ROUTED_SOCIALS as $other=>$otherSocial){
        if($other!==$platform && strpos($otherSocial['columnPrefix'],$social['columnPrefix'])===0){
            throw new Exception("The columnPrefix of ".$platform." is the start of ".$other."'s: make them distinct");
        }
    }
    require_once __DIR__."/".basename($social['handlerFile']);
}

function USIIsSupportedPlatform($platform){
    return is_string($platform) && isset($GLOBALS['ROUTED_SOCIALS'][$platform]);
}
function USIPlatformFunction($platform,$function){
    //The full name of a platform's function, e.g. "Dwight\Telegram\NormalizeSocialUID".
    //$function is always a fixed name written in this file, never request data.
    return $GLOBALS['ROUTED_SOCIALS'][$platform]['namespace']."\\".$function;
}

//---- Identifiers ----
function USINormalizeIdentifier($platform,$identifier){
    //The identifier as stored in the DB, or NULL if the platform or the identifier isn't valid
    if(!USIIsSupportedPlatform($platform)){
        return NULL;
    }
    $function=USIPlatformFunction($platform,"NormalizeSocialUID");
    return $function($identifier);
}
function USIIsValidIdentifier($platform,$identifier){
    return USINormalizeIdentifier($platform,$identifier)!==NULL;
}
function USIGetUserBySocialIdentifier($platform,$identifier){
    //The user's public columns, or NULL if not found. Check the platform and
    //the identifier before calling: NULL also comes back if they aren't valid.
    $identifier=USINormalizeIdentifier($platform,$identifier);
    if($identifier===NULL){
        return NULL;
    }else{
        $column=$GLOBALS['ROUTED_SOCIALS'][$platform]['identifierColumn'];
        require "./incls/incls.dbh.php";
        $statement = $conn->prepare("SELECT `UUID`,`FriendlyName`,`Redacted` FROM `dwight-overseen-users` WHERE `".$column."`= ?;");
        $statement->bind_param("s",$identifier);
        $statement->execute();
        $Res=$statement->get_result();
        $Row = mysqli_fetch_assoc($Res);
        if(isset($Row['UUID']) && $Row['UUID']!=""){
            return $Row;
        }
        return NULL;
    }
}

//---- Fields to add or edit a user ----
function USIIsAllowedColumn($platform,$column){
    //A platform may only write its own columns: they start with its columnPrefix
    //and really exist in dwight-overseen-users. So a platform file can never
    //target Redacted, PseudoID, UUID...
    static $existing=NULL;
    if(!is_string($column) || !preg_match('/^[A-Za-z0-9]+$/',$column)){
        return FALSE;
    }
    if(strpos($column,$GLOBALS['ROUTED_SOCIALS'][$platform]['columnPrefix'])!==0){
        return FALSE;
    }
    if($existing===NULL){
        require "./incls/incls.dbh.php";
        $existing=[];
        $Res=$conn->query("SHOW COLUMNS FROM `dwight-overseen-users`;");
        while($Row=mysqli_fetch_assoc($Res)){
            $existing[]=$Row['Field'];
        }
    }
    return in_array($column,$existing,TRUE);
}
function USICompileUserFields($platform,$input){
    //Checks the request against the platform's fields: [column=>value] ready to
    //store, or NULL if a required field is missing or a field isn't valid.
    //The identifier column is always among them.
    if(!USIIsSupportedPlatform($platform) || !is_array($input)){
        return NULL;
    }
    $fields=USIPlatformFunction($platform,"UserFields");
    $validate=USIPlatformFunction($platform,"ValidateUserField");
    $compiled=[];
    foreach($fields() as $field=>$definition){
        if(!isset($input[$field]) || $input[$field]===""){
            if($definition['required']){
                return NULL;
            }
            continue;
        }
        if($definition['column']===$GLOBALS['ROUTED_SOCIALS'][$platform]['identifierColumn']){
            //The identifier is always stored exactly as lookups search it, so
            //the same account can't be added twice in two spellings
            $value=USINormalizeIdentifier($platform,$input[$field]);
        }else{
            $value=$validate($field,$input[$field]);
        }
        if($value===NULL || !USIIsAllowedColumn($platform,$definition['column'])){
            return NULL;
        }
        $compiled[$definition['column']]=$value;
    }
    if(!isset($compiled[$GLOBALS['ROUTED_SOCIALS'][$platform]['identifierColumn']])){
        return NULL;
    }
    return $compiled;
}
