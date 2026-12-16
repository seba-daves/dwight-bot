<?php
//Sessions and login verification: who is logged in, and how they get in.
//Included by api/index.php. The app logic only calls Login(), CheckAuth(),
//IsAuthorized(), GetUID(), GetUUID(), GetUsername(), GetPrivileges(), Logout()
//and the Get[X]Of($uuid) lookups of other admins.

$SESSION_VERSION=1;           //Bump it to log everyone out
$SESSION_IDLE_TIMEOUT=7200;   //Seconds without requests before logout (2h)
$SESSION_MAX_AGE=43200;       //Seconds since login before logout, even if active (12h)
//Checked when the username doesn't exist, so a wrong username takes as long
//as a wrong password (otherwise response times reveal which usernames exist).
//Its result is ignored. Regenerate it if you change the bcrypt cost.
$DUMMY_HASH='$2y$10$xxM8LYX0hzs5i0imESb/OuhywIJTP0hKAANBld7l2viJVrf2DXKEC';

function Login($username,$password){
    //Checks the credentials and logs in. Always ends with a Notice or an Error.
    if(TooManyAttempts($username)){
        Error(6);
    }
    require "./incls/incls.dbh.php";
    $statement = $conn->prepare("SELECT * FROM `dwight-admins` WHERE `Username`= ? AND `IsActive`=1;");
    $statement->bind_param("s",$username);
    $statement->execute();
    $Res=$statement->get_result();
    $Row = mysqli_fetch_assoc($Res);

    //An account with an empty Hash can't log in (the Dwight bot account)
    if(isset($Row['ID']) && $Row['ID']!="" && $Row['Hash']!=""){
        if(password_verify($password,$Row['Hash'])){
            if(password_needs_rehash($Row['Hash'], PASSWORD_DEFAULT)){
                UpdateHash($Row['ID'],$password);
            }
            // Prevent session fixation by regenerating session id after login
            session_regenerate_id(true);
            $_SESSION=[];
            $_SESSION['dwight_uid']=$Row['ID'];
            $_SESSION['dwight_uuid']=$Row['UUID'];
            $_SESSION['dwight_uname']=$Row['Username'];
            $_SESSION['dwight_privileges']=$Row['Privileges'];
            $_SESSION['dwight_sessver']=$GLOBALS['SESSION_VERSION'];
            $_SESSION['dwight_logintime']=time();
            $_SESSION['dwight_lastseen']=time();
            ClearFailedAttempts($username);
            Notice(0,"",["csrf"=>GetCsrfToken(),"username"=>$Row['Username']]);
        }else{
            RecordFailedAttempt($username);
            Error(2);
        }
    }else{
        password_verify($password,$GLOBALS['DUMMY_HASH']);
        RecordFailedAttempt($username);
        Error(2);
    }
}
function StartSession(){
    if (session_status() === PHP_SESSION_NONE) {
        ini_set("session.use_strict_mode","1");
        //$HTTPS_MODE (incls.dbh.php) says whether users are on HTTPS. PHP can't
        //tell by itself: behind a proxy it may see plain HTTP.
        //A different cookie name per mode: browsers don't let a plain-HTTP page
        //overwrite an HTTPS-only cookie with the same name, so after switching
        //HTTPS -> HTTP the login would silently fail until the browser is closed.
        //"__Secure-" also makes the browser refuse the cookie without HTTPS.
        session_name($GLOBALS['HTTPS_MODE'] ? "__Secure-DWIGHTSESSID" : "DWIGHTSESSID");
        session_set_cookie_params([
            "lifetime"=>0,
            "path"=>"/",
            "secure"=>$GLOBALS['HTTPS_MODE'],    //HTTPS mode: sent only over HTTPS
            "httponly"=>true,       //JavaScript can't read it
            "samesite"=>"Strict"    //not sent by requests coming from other sites
        ]);
        session_start();
    }
}
function Logout(){
    StartSession();
    $_SESSION=[];
    $params=session_get_cookie_params();
    setcookie(session_name(),"",[
        "expires"=>time()-3600,
        "path"=>$params['path'],
        "secure"=>$params['secure'],
        "httponly"=>$params['httponly'],
        "samesite"=>$params['samesite']
    ]);
    session_destroy();
}
function CheckAuth(){
    StartSession();
    if(isset($_SESSION['dwight_sessver']) && $_SESSION['dwight_sessver']!=$GLOBALS['SESSION_VERSION']){
        Logout();
        return FALSE;
    }else{
        if(isset($_SESSION['dwight_uid']) && isset($_SESSION['dwight_uuid']) && isset($_SESSION['dwight_uname']) && isset($_SESSION['dwight_logintime']) && isset($_SESSION['dwight_lastseen'])){
            $now=time();
            if($now-$_SESSION['dwight_lastseen']>$GLOBALS['SESSION_IDLE_TIMEOUT'] || $now-$_SESSION['dwight_logintime']>$GLOBALS['SESSION_MAX_AGE']){
                Logout();
                return FALSE;
            }
            require "./incls/incls.dbh.php";
            //The session belongs to the admin with this ID *and* this UUID. If that admin
            //no longer exists, was deactivated, got a new UUID or can no longer log in
            //(empty Hash), there's no one for this session to belong to: log out.
            $statement = $conn->prepare("SELECT * FROM `dwight-admins` WHERE `ID`= ? AND `UUID`= ? AND `IsActive`= 1;");
            $statement->bind_param("is",$_SESSION['dwight_uid'],$_SESSION['dwight_uuid']);
            $statement->execute();
            $Res=$statement->get_result();
            $Row = mysqli_fetch_assoc($Res);

            //Same username too?
            if(isset($Row['ID']) && $Row['ID']!="" && $Row['Hash']!=""){
                if($Row['Username']==$_SESSION['dwight_uname']){
                    $_SESSION['dwight_privileges']=$Row['Privileges'];
                    $_SESSION['dwight_lastseen']=$now;
                    return TRUE;
                }
            }
            Logout();
            return FALSE;
        }
    }
    return FALSE;
}
function UpdateHash($uid,$password){
    require "./incls/incls.dbh.php";
    $hash=password_hash($password, PASSWORD_DEFAULT);
    $statement = $conn->prepare("UPDATE `dwight-admins` SET `Hash`= ? WHERE `ID`= ?;");
    $statement->bind_param("si",$hash,$uid);
    $statement->execute();
}
function IsAuthorized(){
    //A valid API token was already checked before the switch
    if($GLOBALS['AUTH_TYPE']=="token"){
        return TRUE;
    }
    return CheckAuth();
}
function GetUID(){
    //Internal ID: only for queries. Never send it outside (JSON, URLs, logs
    //shown to users): use GetUUID() for anything that leaves the server.
    if($GLOBALS['AUTH_TYPE']=="token"){
        return $GLOBALS['TOKEN_ADMIN']['ID'];
    }
    $UID=$_SESSION['dwight_uid'];
    return $UID;
}
function GetUUID(){
    //Public identifier of the logged-in admin: the one to send outside
    if($GLOBALS['AUTH_TYPE']=="token"){
        return $GLOBALS['TOKEN_ADMIN']['UUID'];
    }
    return $_SESSION['dwight_uuid'];
}
function GetUsername(){
    if($GLOBALS['AUTH_TYPE']=="token"){
        return $GLOBALS['TOKEN_ADMIN']['Username'];
    }
    return $_SESSION['dwight_uname'];
}
function GetPrivileges(){
    //Privileges of the logged-in admin. With a session they are reloaded from
    //the DB at every CheckAuth(), so a change applies from the next request.
    if($GLOBALS['AUTH_TYPE']=="token"){
        return $GLOBALS['TOKEN_ADMIN']['Privileges'];
    }
    return $_SESSION['dwight_privileges'];
}
function ACLevaluation($privileges,$required){
    //Does $privileges reach $required? S (superuser) > A (admin) > M (moderator)
    switch($required){
        case "M":
            if($privileges==="A" || $privileges==="M" || $privileges==="S"){
                return TRUE;
            }else{
                return FALSE;
            }
        case "A":
            if($privileges==="A" || $privileges==="S"){
                return TRUE;
            }else{
                return FALSE;
            }
        case "S":
            if($privileges==="S"){
                return TRUE;
            }else{
                return FALSE;
            }
        default:
            //Unknown level (a typo?): never grant
            return FALSE;
    }
}

//Lookups of *another* admin by UUID, e.g. to crosscheck an operation that
//involves more than one admin (who issued a ban vs who is revoking it).
//They find deactivated admins too, so past actions can still be attributed,
//but GetPrivilegesOf() returns NULL for them: a deactivated admin has no
//privileges. Unknown or malformed UUIDs give NULL everywhere.
function GetAdminOf($uuid){
    static $cache=[];
    if(!is_string($uuid) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',$uuid)){
        return NULL;
    }
    $uuid=strtolower($uuid);
    if(!array_key_exists($uuid,$cache)){
        require "./incls/incls.dbh.php";
        $statement = $conn->prepare("SELECT `ID`,`UUID`,`Username`,`Privileges`,`IsActive` FROM `dwight-admins` WHERE `UUID`= ?;");
        $statement->bind_param("s",$uuid);
        $statement->execute();
        $Res=$statement->get_result();
        $Row = mysqli_fetch_assoc($Res);
        $cache[$uuid]=(isset($Row['ID']) && $Row['ID']!="") ? $Row : NULL;
    }
    return $cache[$uuid];
}
function GetUIDOf($uuid){
    //Internal ID: only for queries, never send it outside (like GetUID())
    $Admin=GetAdminOf($uuid);
    return $Admin===NULL ? NULL : $Admin['ID'];
}
function GetUsernameOf($uuid){
    $Admin=GetAdminOf($uuid);
    return $Admin===NULL ? NULL : $Admin['Username'];
}
function IsActiveOf($uuid){
    $Admin=GetAdminOf($uuid);
    return $Admin!==NULL && $Admin['IsActive']==1;
}
function GetPrivilegesOf($uuid){
    if(!IsActiveOf($uuid)){
        return NULL;
    }
    return GetAdminOf($uuid)['Privileges'];
}
function GetBearerToken(){
    //Apache sometimes hides the Authorization header from PHP: api/.htaccess passes it on
    $header="";
    if(isset($_SERVER['HTTP_AUTHORIZATION'])){
        $header=$_SERVER['HTTP_AUTHORIZATION'];
    }else if(isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])){
        $header=$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if(preg_match('/^Bearer\s+(\S+)$/i',trim($header),$matches)){
        return $matches[1];
    }
    return "";
}
function CheckApiToken($token){
    //TODO: API access isn't implemented yet, so every token is refused.
    //To implement it:
    // - add a `dwight-api-tokens` table (AdminID, TokenHash, Name, CreatedAt, LastUsedAt, RevokedAt)
    // - store only hash("sha256",$token), never the token itself
    // - look up the hash (not revoked, admin still IsActive=1)
    // - on success fill $GLOBALS['TOKEN_ADMIN'] with the admin row (ID, UUID, Username, Privileges)
    //   and return TRUE: GetUID(), GetUUID(), GetUsername(), GetPrivileges() and
    //   IsAuthorized() already use it
    $GLOBALS['TOKEN_ADMIN']=NULL;
    return FALSE;
}
