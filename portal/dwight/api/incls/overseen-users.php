<?php
//Creating and reading the list of overseen users (soft deletion and redaction
//will come later). Platform-specific values arrive already checked by the USI
//(USICompileUserFields() in socials/social-router.php).
//GetOverseenUser() and GetPseudo() return whole rows, internal IDs included:
//use them inside the API only, never send them as they are.

function GetOverseenUser($uuid){
    //Returns the row for the given UUID, or NULL if not found or not a UUID
    if(!IsUUID($uuid)){
        return NULL;
    }else{
        require "./incls/incls.dbh.php";
        $statement = $conn->prepare("SELECT * FROM `dwight-overseen-users` WHERE `UUID`= ?;");
        $statement->bind_param("s",$uuid);
        $statement->execute();
        $Res=$statement->get_result();
        $Row = mysqli_fetch_assoc($Res);
        if(isset($Row['ID']) && $Row['ID']!=""){
            return $Row;
        }
        return NULL;
    }
}
function GetPseudo($uuid){
    //Returns the pseudo user's row for the given UUID, or NULL if not found or not a UUID
    if(!IsUUID($uuid)){
        return NULL;
    }else{
        require "./incls/incls.dbh.php";
        $statement = $conn->prepare("SELECT * FROM `dwight-pseudo-users` WHERE `UUID`= ?;");
        $statement->bind_param("s",$uuid);
        $statement->execute();
        $Res=$statement->get_result();
        $Row = mysqli_fetch_assoc($Res);
        if(isset($Row['ID']) && $Row['ID']!=""){
            return $Row;
        }
        return NULL;
    }
}
function AddOverseenUser($friendlyName,$fields,$pseudo=NULL){
    //Adds a user and returns its new UUID, or NULL if a user with the same
    //identifier already exists.
    //$fields: [column=>value] from USICompileUserFields(), the only place
    //column names come from. $pseudo: a row from GetPseudo() to link it to.
    require "./incls/incls.dbh.php";
    $uuid=NewUUID();
    $pseudoID=($pseudo===NULL) ? NULL : $pseudo['ID'];
    $linkedBy=($pseudo===NULL) ? NULL : GetUID();
    $columns="`UUID`,`FriendlyName`,`PseudoID`,`PseudoLinkedBy`,`PseudoLinkedAt`";
    $placeholders="?,?,?,?,IF(? IS NULL,NULL,current_timestamp())";
    $types="ssiii";
    $values=[$uuid,$friendlyName,$pseudoID,$linkedBy,$pseudoID];
    foreach($fields as $column=>$value){
        $columns.=",`".$column."`";
        $placeholders.=",?";
        $types.="s";
        $values[]=$value;
    }
    $statement = $conn->prepare("INSERT INTO `dwight-overseen-users` (".$columns.") VALUES (".$placeholders.");");
    $statement->bind_param($types,...$values);
    try{
        $statement->execute();
    }catch(mysqli_sql_exception $e){
        if($e->getCode()==1062){
            //Duplicate key: someone added the same account in the meantime
            return NULL;
        }
        throw $e;
    }
    return $uuid;
}
