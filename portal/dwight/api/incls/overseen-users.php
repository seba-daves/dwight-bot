<?php
//Creating, reading, updating and deleting the list of overseen users.
function GetOverseenUser($uuid){
    if(!is_string($uuid) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',$uuid)){
        return NULL;
    }else{
        //Returns the row for the given UUID, or NULL if not found. The UUID is a string.
        $conn=$GLOBALS['dwight_conn'];
        $stmt=$conn->prepare("SELECT * FROM `dwight-overseen-users` WHERE `UUID`=?;");
        $stmt->bind_param("s",$uuid);
        $stmt->execute();
        $result=$stmt->get_result();
        if($result && $result->num_rows>0){
            return $result->fetch_assoc();
        }
        return NULL;
    }
}
function GetPseudo($uuid){
    if(!is_string($uuid) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',$uuid)){
        return NULL;
    }else{
        //Returns the row for the given UUID, or NULL if not found. The UUID is a string.
        $conn=$GLOBALS['dwight_conn'];
        $stmt=$conn->prepare("SELECT * FROM `dwight-pseudo-users` WHERE `UUID`=?;");
        $stmt->bind_param("s",$uuid);
        $stmt->execute();
        $result=$stmt->get_result();
        if($result && $result->num_rows>0){
            return $result->fetch_assoc();
        }
        return NULL;
    }
}
