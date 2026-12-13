/* Swaps every flat icon (Material ligature, lucide SVG, Boxicons, Bootstrap Icons) for the multicolour
   set in /images/sf-icons (not /icons: Apache reserves that path). Only marks the element; its text and children stay, so app code is unaffected.
   A new icon name needs one line here (rule: no flat icons, see .claude/skills/soundfresh-ui). */
(function () {
    var base = new URL('../images/sf-icons/', document.currentScript.src).href;
    var MATERIAL = {"redo":"refresh","overview":"catalog","pending_actions":"clock","published_with_changes":"sync","arrow_upload_progress":"upload","account_balance":"bank","account_balance_wallet":"wallet","account_circle":"account","add":"plus","add_circle":"plus","add_circle_outline":"plus","admin_panel_settings":"admin","album":"album","all_inclusive":"infinity","arrow_back":"left","arrow_forward":"right","artist":"mic","mic":"mic","mic_external_on":"mic","assignment_late":"warning","warning_amber":"warning","error_outline":"warning","warning":"warning","error":"warning","audio_file":"audio","graphic_eq":"audio","auto_awesome":"sparkle","automation":"automation","badge":"badge","bar_chart":"analytics","insert_chart":"analytics","insights":"analytics","block":"block","bolt":"bolt","business_center":"briefcase","work":"briefcase","business":"building","corporate_fare":"building","calendar_month":"calendar","date_range":"calendar","today":"calendar","campaign":"megaphone","cancel_presentation":"cancel","captive_portal":"portal","chat":"chat","check":"check","check_circle":"check","done_all":"check","task_alt":"check","chevron_right":"chev-right","chevron_left":"chev-left","clear":"close","close":"close","cloud_upload":"cloud-upload","confirmation_number":"ticket","contact_mail":"contact","credit_card":"card","dark_mode":"moon","light_mode":"sun","delete":"trash","delete_outline":"trash","description":"document","article":"document","download":"download","draft":"draft","draw":"pencil","edit":"pencil","edit_note":"pencil","email":"email","mail":"email","equalizer":"equalizer","euro_symbol":"euro","event_available":"event-ok","expand_more":"down","expand_less":"up","fact_check":"file-ok","file_present":"file-ok","file_upload":"upload","upload":"upload","upload_file":"upload","filter_alt":"filter","folder_off":"folder-off","folder_open":"folder","folder":"folder","folder_shared":"folder-share","gavel":"gavel","group":"group","groups":"group","group_add":"group-add","handshake":"handshake","headphones":"headphones","help":"help","help_outline":"help","history":"history","home":"home","home_work":"home","hourglass_empty":"hourglass","hub":"hub","icon":"shapes","category":"shapes","image":"image","photo":"image","inbox":"inbox","info":"info","insert_drive_file":"file","inventory_2":"box","layers":"layers","library_music":"music","music_note":"music","library_add":"plus","language":"language","lightbulb":"bulb","live_tv":"tv-live","location_city":"city","location_on":"pin","place":"pin","lock":"lock","lock_open":"unlock","lock_reset":"lock-reset","logout":"logout","manage_search":"manage-search","map":"map","mark_email_read":"mail-read","markunread_mailbox":"mailbox","menu":"menu","more_horiz":"more","more_vert":"more","music_off":"music-off","new_releases":"new","notifications":"notifications","open_in_new":"external","paid":"dollar","payments":"payments","picture_as_pdf":"pdf","pdf":"pdf","person":"person","person_outline":"person","person_add":"person-add","person_add_alt":"person-add","phone":"phone","pinboard":"pinboard","play_circle":"play","play_arrow":"play","priority_high":"priority","public":"globe","public_off":"globe-off","queue":"queue","queue_music":"queue","radio_button_checked":"radio","receipt_long":"receipt","receipt":"receipt","refresh":"refresh","remove":"minus","remove_circle":"minus","rocket_launch":"rocket","save":"save","schedule":"clock","search":"search","send":"send","settings_suggest":"settings","settings":"settings","store":"store","storage":"storage","sync":"sync","table_rows":"table","touch_app":"touch","trending_down":"trend-down","trending_up":"trend-up","tune":"tune","undo":"undo","verified":"verified","verified_user":"verified","visibility":"eye","visibility_off":"eye-off","star":"star","crown":"crown"};
    var CLASSES = {"circle-alert":"warning","alert-circle":"warning","triangle-alert":"warning","alert-triangle":"warning","bi-exclamation-circle":"warning","bi-exclamation-triangle":"warning","barcode":"barcode","calendar":"calendar","calendar-clock":"clock","clock":"clock","check":"check","check-circle-2":"check","circle-check":"check","circle-check-big":"check","bi-check-circle":"check","chevron-down":"down","bx-chevron-down":"down","chevron-up":"up","bx-chevron-up":"up","chevron-right":"chev-right","chevron-left":"chev-left","code":"code","code-xml":"code","disc":"album","disc-3":"album","edit-3":"pencil","pen-line":"pencil","file-audio":"audio","file-plus-2":"file","file-plus":"file","file-text":"file","file-spreadsheet":"table","folder-search":"manage-search","gauge":"gauge","globe":"globe","info":"info","bi-info-circle":"info","lock":"lock","mic-2":"mic","mic-vocal":"mic","music":"music","music-2":"music","music-4":"music","plus":"plus","refresh-cw":"refresh","search":"search","tag":"tag","trash-2":"trash","bx-trash":"trash","users":"group","x":"close","bx-x":"close","bx-home-alt":"home","bx-left-arrow-alt":"left","bx-right-arrow-alt":"right","bx-download":"download","bx-dots-vertical-rounded":"more"};
    var SELECTOR = '.material-symbols-outlined,.material-symbols-rounded,.material-icons-outlined,.material-icons,.material-icons-round,svg.lucide,i.bx,i.bi';

    function nameFor(el) {
        var cls = (el.getAttribute('class') || '').split(/\s+/);
        if (cls.some(function (c) { return c.indexOf('material-') === 0; })) return MATERIAL[el.textContent.trim()];
        for (var i = 0; i < cls.length; i++) {
            var key = cls[i].indexOf('lucide-') === 0 ? cls[i].slice(7) : cls[i];
            if (Object.prototype.hasOwnProperty.call(CLASSES, key)) return CLASSES[key];
        }
    }

    function paint(el) {
        var name = nameFor(el);
        if (!name) {
            if (el.hasAttribute('data-sf')) el.removeAttribute('data-sf');
            return;
        }
        if (el.getAttribute('data-sf') === name) return;
        el.setAttribute('data-sf', name);
        el.style.setProperty('--sf-i', 'url("' + base + name + '.svg")');
    }

    function scan(node) {
        if (node.nodeType !== 1) node = node.parentElement;
        if (!node) return;
        var own = node.closest(SELECTOR);
        if (own) paint(own);
        node.querySelectorAll(SELECTOR).forEach(paint);
    }

    new MutationObserver(function (changes) {
        changes.forEach(function (change) {
            if (change.type !== 'childList') return scan(change.target);
            // Only what was added, plus the icon whose text was replaced.
            var host = change.target.nodeType === 1 && change.target.closest(SELECTOR);
            if (host) paint(host);
            change.addedNodes.forEach(function (node) { if (node.nodeType === 1) scan(node); });
        });
    }).observe(document.documentElement, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['class'] });
    scan(document.documentElement);
})();
