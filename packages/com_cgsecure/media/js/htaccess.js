/**
 * @component     CG Secure
 * @license https://www.gnu.org/licenses/gpl-3.0.html GNU/GPL
 * @copyright (C) 2026 ConseilGouz. All Rights Reserved.
 * @author ConseilGouz 
**/
var cgsecureinprogress;

document.addEventListener('DOMContentLoaded', function(){
    htaccess0 = document.querySelector('input[id="jform_htaccess0"]');
    htaccess1 = document.querySelector('input[id="jform_htaccess1"]');
    blockip0 = document.querySelector('input[id="jform_blockip0"]');
    blockip1 = document.querySelector('input[id="jform_blockip1"]');
    blockip2 = document.querySelector('input[id="jform_blockip2"]');
    blockipv60 = document.querySelector('input[id="jform_blockipv60"]');
    blockipv61 = document.querySelector('input[id="jform_blockipv61"]');
    blockai0 = document.querySelector('input[id="jform_blockai0"]');
    blockai1 = document.querySelector('input[id="jform_blockai1"]');
    blockai2 = document.querySelector('input[id="jform_blockai2"]');
    blockhotlink0 = document.querySelector('input[id="jform_blockhotlink0"]');
    blockhotlink1 = document.querySelector('input[id="jform_blockhotlink1"]');
    matomo0 = document.querySelector('input[id="jform_matomo0"]');
    matomo1 = document.querySelector('input[id="jform_matomo1"]');
    folders = document.querySelector('#jform_folders');

    ['click', 'mouseup', 'touchstart'].forEach(type => {    
        htaccess0.addEventListener(type, function(){
            security = document.querySelector('input[id="jform_security"]').value;
            htaccess(0,security); // delete htaccess
            htaccess(2,security); // delete hacker IPs lines 
            block1 = document.querySelector('input[id="jform_blockip1"]');
            block1.removeAttribute('checked');
            lbl = document.querySelector('label[for="jform_blockip1"]');
            removeClass(lbl,"active");
            removeClass(lbl,"btn-success");
            block0 = document.querySelector('input[id="jform_blockip0"]');
            block0.setAttribute('checked','checked');
            lbl = document.querySelector('label[for="jform_blockip0"]');
            lbl.classList.add("active");
            lbl.classList.add("btn-danger");
            security = document.querySelector('input[id="jform_security"]');
            security.value = '0'; // reset security value
        })
        htaccess1.addEventListener(type,function(){
            security = document.querySelector('input[id="jform_security"]');
            if (security.value == '0') {// security not initialized
                $security = Math.random();                     // create a random value
                security.value = $security;
            } else { // already exists
                $security = security.value;
            }
            htaccess(1,$security); // create htaccess
        })
        blockip0.addEventListener(type,function(){ // delete IPs
            security = document.querySelector('input[id="jform_security"]');
            htaccess(2,security.value);
        })
        blockip1.addEventListener(type,function(){ // add IPs
            security = document.querySelector('input[id="jform_security"]');
            htaccess(5,security.value);
        })
        blockip2.addEventListener(type,function(){ // add IPs
            security = document.querySelector('input[id="jform_security"]');
            htaccess(52,security.value);
        })
        blockipv60.addEventListener(type,function(){ // delete IPs V6
            security = document.querySelector('input[id="jform_security"]');
            htaccess(6,security.value);
        })
        blockipv61.addEventListener(type,function(){ // add IPs V6
            security = document.querySelector('input[id="jform_security"]');
            htaccess(7,security.value);
        })
        blockai0.addEventListener(type,function(){ // delete AI Bots
            security = document.querySelector('input[id="jform_security"]');
            htaccess(3,security.value);
        })
        blockai1.addEventListener(type,function(){ // add  AI Bots : no report
            security = document.querySelector('input[id="jform_security"]');
            htaccess(4,security.value);
        })
        blockai2.addEventListener(type,function(){ // add  AI Bots : report
            security = document.querySelector('input[id="jform_security"]');
            htaccess(4,security.value);
        })
        blockhotlink0.addEventListener(type,function(){ // delete hotlink block
            security = document.querySelector('input[id="jform_security"]');
            htaccess(8,security.value);
        })
        blockhotlink1.addEventListener(type,function(){ // add  hotlink block
            security = document.querySelector('input[id="jform_security"]');
            htaccess(9,security.value);
        })
        matomo0.addEventListener(type,function(){ // delete matomo bad referers list
            security = document.querySelector('input[id="jform_security"]');
            htaccess(10,security.value);
        })
        matomo1.addEventListener(type,function(){ // add  matomo bad referers list
            security = document.querySelector('input[id="jform_security"]');
            htaccess(11,security.value);
        })
        folders.addEventListener('change',function(e){ // api checkboxes
            security = document.querySelector('input[id="jform_security"]');
            let target = e.target;
            let value = target.value;
            switch(value) {
                case 'api' :        box = 20; break;
                case 'cli' :        box = 22; break;
                case 'components' : box = 24; break;
                case 'files' :      box = 26; break;
                case 'images' :     box = 28; break;
                case 'includes' :   box = 30; break;
                case 'language' :   box = 32; break;
                case 'layouts' :    box = 34; break;
                case 'libraries' :  box = 36; break;
                case 'media' :      box = 38; break;
                case 'modules' :    box = 40; break;
                case 'plugins' :    box = 42; break;
                case 'templates' :  box = 44; break;
            }
             if (target.checked) {
                htaccess(box + 1,security.value);
            } else {
                htaccess(box,security.value);
            }
        })
	})
    multi = document.querySelector('input[id="jform_multisite"]')
	if (multi.value == "") multi.value = document.URL.split("/")[2];
});
function htaccess(access,security) {
	var token = document.querySelector("#token").getAttribute("name");
    if (cgsecureinprogress) return;
    var appconfig = document.querySelector('.nr-app-config');
    var cgmodal = document.getElementById('cgsecure_modal');
    if (cgmodal) {
        cgmodal.classList.add('show');
        cgmodal.style.display = 'block';
        appconfig.style.pointerEvents = "none";
    }
    reload = document.querySelector('#reload');
    reload.style.display = "none";
    cgsecureinprogress = true;
    url = '?'+token+'=1&option=com_cgsecure&task=display&type=htaccess&access='+access+'&security='+security+'&format=json';
	Joomla.request({
		method : 'POST',
		url : url,
		onSuccess: function(data, xhr) {
            var result = JSON.parse(data);
            res = result.data.retour;
            console.log('res : '+res);
            document.querySelector('#result_wd').innerHTML = res;
            cgsecureinprogress = false;
            reload.style.display = "block";
            if (cgmodal) {
                cgmodal.classList.remove('show');
                cgmodal.style.display = 'none';
                appconfig.style.pointerEvents = "all";
            }
           //  Joomla.submitbutton('config.apply'); // force save config.
		},
		error: function(message) {
            console.log(message.responseText);
            cgsecureinprogress = false;
            if (cgmodal) cgmodal.classList.remove('show');
            appconfig.style.pointerEvents = "all";
        }
	});	
}
removeClass = function (el, cl) {
    var regex = new RegExp('(?:\\s|^)' + cl + '(?:\\s|$)');
    el.className = el.className.replace(regex, ' ');
}
