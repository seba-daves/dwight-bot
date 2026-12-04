<?php
    $ROUTED_SOCIALS=array(
        "telegram"=>array(
            "name"=>"Telegram",
            "handlerFile"=>"telegram.php"
        )
    );
function IsSupportedPlatform($platform){
    return is_string($platform) && isset($GLOBALS['ROUTED_SOCIALS'][$platform]);
}