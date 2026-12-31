<?php
/**
 * @component     CG Secure
 * @license https://www.gnu.org/licenses/gpl-3.0.html GNU/GPL
 * @copyright (C) 2026 ConseilGouz. All Rights Reserved.
 * @author ConseilGouz
**/
// no direct access
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;


/** @var Joomla\CMS\WebAsset\WebAssetManager $wa */
$wa = $this->document->getWebAssetManager();
$wa->useScript('keepalive')
	->useScript('form.validate');
$comfield	= 'media/com_cgsecure/';
$wa->registerAndUseScript('ip', $comfield.'js/ip.js');
?>
<div class="span12">
<div class="nr-app nr-app-page">
    <div class="nr-row">
        <div class="nr-main-container">
            <div class="nr-main-content">
        		<form action="<?php echo Route::_('index.php?option=com_cgsecure&layout=edit&id='.(int) $this->item->id); ?>" method="post" name="adminForm"  class="form-validate" id="adminForm" >
    		      <div class="form-horizontal">
                    	<?php 
                            foreach ($this->form->getFieldSets() as $key => $fieldset)
                            {
                                echo $this->form->renderFieldSet($fieldset->name);
                            }
                        ?>
        		    </div>
                    <input id="result" type="text" style="display:none" readonly="readonly" />
        		    <input id="token" type="hidden" name="<?php echo Session::getFormToken();?>" value="1" />
				    <input type="hidden" name="task" value="" />

        		</form>
            </div>
        </div>
    </div>
</div>
</div>
