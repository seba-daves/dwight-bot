<?php
require "./incls/rateandsecurity.php";   //methods, CSRF, rate limits: checked before every action
require "./incls/auth.php";              //sessions and login
require "./incls/overseen-users.php";    //methods to manage the list of overseen users
require "./socials/social-router.php";   //the list of supported platforms

$action=CheckRequest();

switch ($action){
    case "session":
        //Called when the login page loads: gives the CSRF token and tells if you're already logged in
        $loggedIn=CheckAuth();
        $json=[];
        $json["csrf"]=GetCsrfToken();
        $json["loggedIn"]=$loggedIn;
        $json["username"]=$loggedIn ? $_SESSION['dwight_uname'] : NULL;
        SendJSON($json);
        break;
    case "login":
        if(isset($_POST['username']) && isset($_POST['password']) && is_string($_POST['username']) && is_string($_POST['password']) && trim($_POST['username'])!="" && $_POST['password']!="" && mb_strlen($_POST['username'])<=64 && strlen($_POST['password'])<=1024){
            Login(trim($_POST['username']),$_POST['password']);
        }else{
            Error(1);
        }
        break;
    case "verify":
        if(CheckAuth()){
            Notice(1,"",["csrf"=>GetCsrfToken(),"username"=>$_SESSION['dwight_uname']]);
        }else{
            Error(3);
        }
        break;
    case "logout":
        Logout();
        Notice(2);
        break;
    case "whoami":
        //Works for both a logged-in admin and an API token: handy to test the bot's token
        if(IsAuthorized()){
            $json=[];
            $json["uuid"]=GetUUID();
            $json["username"]=GetUsername();
            $json["privileges"]=GetPrivileges();
            $json["authType"]=$GLOBALS['AUTH_TYPE'];
            SendJSON($json);
        }else{
            Error(3);
        }
        break;
    case "add-overseen-user":
        //Adds a user of one platform. Fields: friendlyname, platform, the
        //platform's own fields (Telegram: uid, username) and, to link it to a
        //person behind several accounts, pseudouuid. Answers with the new UUID.
        if(IsAuthorized()){
            if(ACLevaluation(GetPrivileges(),"M")){
                if(isset($_POST['friendlyname']) && is_string($_POST['friendlyname']) && trim($_POST['friendlyname'])!="" && mb_strlen(trim($_POST['friendlyname']))<=128 && isset($_POST['platform']) && USIIsSupportedPlatform($_POST['platform'])){
                    $fields=USICompileUserFields($_POST['platform'],$_POST);
                    if($fields===NULL){
                        Error(7,"Missing or invalid ".$ROUTED_SOCIALS[$_POST['platform']]['name']." fields");
                    }
                    $pseudo=NULL;
                    if(isset($_POST['pseudouuid']) && $_POST['pseudouuid']!==""){
                        $pseudo=GetPseudo($_POST['pseudouuid']);
                        if($pseudo===NULL){
                            Error(8,"Pseudo user not found");
                        }
                        if($pseudo['MergedInto']!==NULL){
                            Error(7,"This pseudo user was merged into another one: link to that one");
                        }
                        if($pseudo['Redacted']==1){
                            Error(7,"This pseudo user was redacted");
                        }
                    }
                    $uuid=AddOverseenUser(trim($_POST['friendlyname']),$fields,$pseudo);
                    if($uuid===NULL){
                        Error(9,"This account is already an overseen user");
                    }
                    SendJSON(["uuid"=>$uuid]);
                }else{
                    Error(1);
                }
            }else{
                Error(3);
            }
        }else{
            Error(3);
        }
        break;
    //Add the portal's actions here. CSRF is already checked by CheckRequest(),
    //so each action only checks that the caller is logged in.
    //Never send internal IDs (the ID columns) outside: use the UUID columns
    //in every answer, and accept UUIDs as parameters.
    //case "get-bans":
    //    if(IsAuthorized()){
    //        require "./incls/incls.dbh.php";
    //        ...
    //        SendJSON($json);
    //    }else{
    //        Error(3);
    //    }
    //    break;
    default:
        Error(0);
        break;
}

function SendJSON($struct,$code=0){
    http_response_code(200);
    header("Content-Type: application/json");
    header("Cache-Control: no-store");   //never cache API answers (GET ones could be)
    $json=[];
    $json["responseType"]="Data";
    $json["responseCode"]=(string)$code;
    $json["responseData"]=$struct;
    echo json_encode($json);
    exit;
}
function Error($error_id, $error_comment=""){
    switch($error_id){
        case 0:
            $httpCode=400;
            $message="Unspecified Action";
        break;
        case 1:
            $httpCode=400;
            $message="Incomplete Request";
        break;
        case 2:
            $httpCode=401;
            $message="Wrong Credentials";
        break;
        case 3:
            $httpCode=401;
            $message="Not Authorized";
        break;
        case 4:
            $httpCode=405;
            $message="Method Not Allowed";
        break;
        case 5:
            $httpCode=403;
            $message="Invalid CSRF Token";
        break;
        case 6:
            $httpCode=429;
            $message="Too Many Attempts";
        break;
        case 7:
            $httpCode=400;
            $message="Bad Request";
        break;
        case 8:
            $httpCode=404;
            $message="Entity Not Found";
        break;
        case 9:
            $httpCode=409;
            $message="Already Exists";
        break;
        case 99:
            $httpCode=500;
            $message="Server Error";
        break;
        default:
            $httpCode=400;
            $message="Error";
        break;
    }
    if($error_comment!=""){
        $message.=" - ".$error_comment;
    }
    http_response_code($httpCode);
    header("Content-Type: application/json");
    header("Cache-Control: no-store");   //never cache API answers (GET ones could be)
    $json=[];
    $json["responseType"]="Error";
    $json["responseCode"]=(string)$error_id;
    $json["responseData"]=$message;
    $json["result"]=new stdClass();
    echo json_encode($json);
    exit;
}
function Notice($notice_id, $notice_comment="", $result=[]){
    switch($notice_id){
        case 0:
            $message="Successful Login";
        break;
        case 1:
            $message="Authorized";
        break;
        case 2:
            $message="Logged Out";
        break;
        default:
            $message="Notice";
        break;
    }
    if($notice_comment!=""){
        $message.=" - ".$notice_comment;
    }
    http_response_code(200);
    header("Content-Type: application/json");
    header("Cache-Control: no-store");   //never cache API answers (GET ones could be)
    $json=[];
    $json["responseType"]="Notice";
    $json["responseCode"]=(string)$notice_id;
    $json["responseData"]=$message;
    $json["result"]=(object)$result;
    echo json_encode($json);
    exit;
}
