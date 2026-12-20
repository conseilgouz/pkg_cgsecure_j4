/**
* CG Secure Component  - Joomla 4.x/5.x/6.x Component 
* Package			: CG Secure
* copyright 		: Copyright (C) 2026 ConseilGouz. All rights reserved.
* license    		: https://www.gnu.org/licenses/gpl-3.0.html GNU/GPL
*
*/
function changetxt(element) {
   security = document.querySelector('input[id="jform_security"]').value;
   htaccess(80,security); // update display.
}
function loadfilters(element) {
    document.body.appendChild(document.createElement('joomla-core-loader'));
    if (element.selectedIndex < 0) {
        return;
    }
    val = element.value;
    url = '?option=com_cgsecure&task=display&type=specif&folder='+val+'&format=json';
	Joomla.request({
		method : 'POST',
		url : url,
		onSuccess: function(data, xhr) {
            var result = JSON.parse(data);
            if (!result.success) {
                alert(result.message);
                return false;
            }
            textbox = document.getElementById(element.id+'txt');
            textbox.innerHTML = result.data.retour; // empty listbox
            
        }
    })
}

