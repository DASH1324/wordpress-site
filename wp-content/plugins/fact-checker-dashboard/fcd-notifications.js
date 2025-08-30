jQuery(function($){
    function fetchNotifications(){
        $.post(fcdAjax.ajax_url, { action: 'fcd_get_notifications', _ajax_nonce: fcdAjax.nonce }, function(res){
            if(res.success && res.data.length){
                res.data.forEach(function(note){
                    new Notification("Fact Checker Alert", { body: note.message });
                });
            }
        });
    }
    if("Notification" in window && Notification.permission !== "granted"){
        Notification.requestPermission();
    }
    setInterval(fetchNotifications, 30000); // every 30s
});
