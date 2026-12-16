<?php
//Unified Social Interface (USI): the list of supported platforms, and the
//functions that work the same way for all of them. Platform files only check
//and normalize their own values; every query on shared tables is done here.

$ROUTED_SOCIALS=array(
    "telegram"=>array(
        "name"=>"Telegram",
        "handlerFile"=>"telegram.php",
        "namespace"=>"Dwight\\Telegram",
        "identifierColumn"=>"TelegramUID"       //in dwight-overseen-users
    )
);

foreach($ROUTED_SOCIALS as $platform=>$social){
    //A typo in a column name must fail here, not end up in a query
    if(!preg_match('/^[A-Za-z0-9]+$/',$social['identifierColumn'])){
        throw new Exception("Invalid identifierColumn for ".$platform);
    }
    require_once __DIR__."/".basename($social['handlerFile']);
}

function USIIsSupportedPlatform($platform){
    return is_string($platform) && isset($GLOBALS['ROUTED_SOCIALS'][$platform]);
}
function USINormalizeIdentifier($platform,$identifier){
    //The identifier as stored in the DB, or NULL if the platform or the identifier isn't valid
    if(!USIIsSupportedPlatform($platform)){
        return NULL;
    }
    $function=$GLOBALS['ROUTED_SOCIALS'][$platform]['namespace']."\\NormalizeSocialUID";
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
        $statement = $conn->prepare("SELECT * FROM `dwight-overseen-users` WHERE `".$column."`= ?;");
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