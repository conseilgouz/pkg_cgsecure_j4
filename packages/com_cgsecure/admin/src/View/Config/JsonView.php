<?php
/**
 * @component     CG Secure
 * @license https://www.gnu.org/licenses/gpl-3.0.html GNU/GPL
 * @copyright (C) 2026 ConseilGouz. All Rights Reserved.
 * @author ConseilGouz
**/

namespace ConseilGouz\Component\CGSecure\Administrator\View\Config;

defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\AbstractView;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\Component\Scheduler\Administrator\Model\TaskModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use ConseilGouz\CGSecure\Helper\CGSecureHelper;

/**
 * Config View
 */
class JsonView extends AbstractView
{
    protected $app;
    protected $security;
    protected $config;
    public const SERVER_CONFIG_FILE_NONE = '';
    public const SERVER_CONFIG_FILE_HTACCESS = '.htaccess';
    public const SERVER_CONFIG_FILE_ADMIN_HTACCESS = 'administrator/.htaccess';
    public const CGPATH = '/media/com_cgsecure';
    /**
     * AJAX Request
     *
     * @param   string  $tpl  The name of the template file to parse; automatically searches through the template paths.
     *
     * @return  mixed  A string if successful, otherwise a JError object.
     */
    public function display($tpl = null)
    {
        Session::checkToken('get') or die(Text::_('JINVALID_TOKEN'));
        // Check for errors.
        $this->app = Factory::getApplication();
        $input = Factory::getApplication()->getInput();
        $type = $input->get('type');
        $access = (int)$input->get('access');
        $this->security = $input->get('security');
        $user = Factory::getApplication()->getIdentity();
        if (!$user->authorise('core.manage', 'com_cgsecure')) {
            $arr = [];
            $arr['retour'] = 'err : not authorized';
            echo new JsonResponse($arr);
            return;
        }
        $msg = "";
        $wait = self::getServerConfigFilePath('.working'); // create a temp. file to block other requests
        if (file_exists($wait)) {
            $readBuffer = file($wait, FILE_IGNORE_NEW_LINES);
            if (!$readBuffer) {
                // `file` couldn't read the htaccess we can't do anything at this point
                File::delete($wait);
                return;
            }
            foreach ($readBuffer as $id => $line) {
                $current = time();
                $diff = $current - $line;
                if ($diff > 60) { // plus d'une minute : on est perdu ?
                    File::delete($wait);
                } else {
                    $arr = [];
                    $arr['retour'] = 'err : already in progress';
                    echo new JsonResponse($arr);
                    return;
                }
            }
        }
        $msg = time();
        File::write($wait, $msg);
        $table = Factory::getApplication()->bootComponent('com_cgsecure')->getMVCFactory()->createTable('Config');
        $this->config  = $this->getParams();
        if (isset($this->config->security) && !$this->config->security) {
            $this->config->security = $this->security;
        }
        if ($type == 'specif') {
            $folder = $input->get('folder');
            try {
                $msg = self::getFolderSpecif($folder);
            } catch (\Exception $e) {
                $msg = "Err : Get Specif Folder error";
            }
        } elseif ($type == 'robots') {
            if ($access == 0) { // delete CG Secure lines from robots.txt file and delete cg_robots dir
                $msg = $this->delRobots();
            } elseif ($access == 1) {// add CG Secure lines to robots.txt and create cg_robots dir
                $msg = $this->addRobots();
            }
            $this->config->blockbad = $access;
        } elseif ($type == 'htaccess') {
            $this->config  = $this->getParams();
            if ($access == 0) { // delete CG Secure lines from htaccess file
                $msg = $this->delHTAccess();
                $msg .= '<br>'.$this->deleteIPSHTAccess();
                $this->config->htaccess = 0;
                $this->config->blockip = 0;
                $this->config->blockipv6 = 0;
                $this->config->blockai = 0;
                $this->config->blockhotlink = 0;
                // remove cg secure infos from .htaccess in images, media, files, administrator directories
                $this->unprotectdirs();
            } elseif ($access == 1) {// add CG Secure lines to htaccess file
                $msg = $this->addHTAccess();
                $this->config->htaccess = 1;
                if (strpos($msg, 'err : ') === false) {// no error : start update task
                    $this->goCGSecureTask();
                }
                // add .htaccess in images, media, files, administrator directories
                $this->protectdirs();
            } elseif ($access == 2) { // delete hackers IP
                $this->config->blockip = 0;
                $msg = $this->deleteIPSHTAccess();
            } elseif ($access == 3) { // delete AI bots
                $this->config->blockai = 0;
                $msg = $this->deleteAIHTAccess();
            } elseif ($access == 4) { // add AI bots
                $this->config->blockai = 1;
                $msg = $this->addAIHTAccess();
            } elseif ($access == 5) { // add hackers IP
                $blockipv6  = isset($this->config->blockipv6) && $this->config->blockipv6 == 1;
                $this->config->blockip = 1;
                $msg = $this->addIPSHTAccess($blockipv6);
            } elseif ($access == 52) { // add hackers family IP
                $blockipv6  = isset($this->config->blockipv6) && $this->config->blockipv6 == 1;
                $this->config->blockip = 2;
                $msg = $this->addFamilyIPSHTAccess($blockipv6);
            } elseif ($access == 6) { // delete hackers IP V6
                $msg = $this->addIPSV6HTAccess(false);
                $this->config->blockipv6 = 0;
            } elseif ($access == 7) { // add hackers IP
                $msg = $this->addIPSV6HTAccess(true);
                $this->config->blockipv6 = 1;
            } elseif ($access == 8) { // delete hotlink block
                $msg = $this->deleteHotlinkHTAccess();
                $this->config->blockhotlink = 0;
            } elseif ($access == 9) { // add hotlink block
                $msg = $this->addHotlinkHTAccess();
                $this->config->blockhotlink = 1;
            } elseif ($access == 10) { // delete matomo bad referers list
                $msg = $this->deleteMatomoHTAccess();
                $this->config->matomo = 0;
            } elseif ($access == 11) { // add matomo bad referers list
                $msg = $this->addMatomoHTAccess();
                $this->config->matomo = 1;
            } elseif ($access >= 20 && $access < 80) { // add/delete htaccess in folders
                $folderslist = [20 => 'api', 21 => "api",22 => 'cli',23 => 'cli',24 => 'components',25 => 'components',
                                26 => 'files',27 => 'files',28 => 'images',29 => 'images',30 => 'include',31 => 'includes',
                                32 => 'language',33 => 'language',34 => 'layouts',35 => 'layouts',36 => 'libraries',37 => 'libraries',
                                38 => 'media',39 => 'media',40 => 'modules',41 => 'modules',42 => 'plugins',43 => 'plugins',
                                44 => 'templates',45 => 'templates'];
                if (!isset($this->config->folders)) {
                    $this->config->folders = CGSecureHelper::$default_folders;
                }
                $folder = $folderslist[$access];
                $folders = $this->config->folders;
                if ($access % 2 == 0) {
                    $msg = $this->removeHTAccessFromFolder($folder);
                    $new = [];
                    foreach ($folders as $one) {
                        if ($one == $folder) {
                            continue;
                        }
                        $new[] = $one;
                    }
                    $folders = $new;
                } else {
                    $msg = $this->addHTAccessInFolder($folder);
                    $key = array_search($folder, $folders);
                    if ($key === false) {
                        $folders[] = $folder;
                    }
                }
                $this->config->folders = $folders;
            } elseif ($access == 80) { // specif text
                $this->updateFolderSpecif();
                $msg = 'ok';
            }
        }
        $table->updateSecureParams(json_encode($this->config));
        File::delete($wait);
        $arr = [];
        $arr['retour'] = $msg;
        echo new JsonResponse($arr);
    }
    // delete CG Secure information in .htaccess file
    private function delHTAccess()
    {
        $serverConfigFile = $this->getServerConfigFile(self::SERVER_CONFIG_FILE_HTACCESS);
        if (!$serverConfigFile) { // no .htaccess file
            return Text::_('CGSECURE_NO_HTACCESS');
        }
        $current = $this->read_current($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
        if (!$current) { // empty .htaccess
            File::delete($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
            return "";
        }
        $cgFile = '';
        $rejips = '';
        if (CGSecureHelper::merge_file($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS), $current, $cgFile, $rejips)) {
            return Text::_('CGSECURE_DEL_HTACCESS');
        } else {
            return 'err : '.Text::_('CGSECURE_DEL_HTACCESS_ERROR');
        }
    }
    // add CG Secure information in .htaccess file
    private function addIPSHTAccess($v6 = false)
    {
        $serverConfigFile = $this->getServerConfigFile(self::SERVER_CONFIG_FILE_HTACCESS);
        if (!$serverConfigFile) { // no .htaccess file
            return Text::_('CGSECURE_NO_HTACCESS');
        }
        $current = $this->read_current_noip($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
        $cgFile = '';
        $ips = CGSecureHelper::get_reject_onerror_list();
        $rejips = CGSecureHelper::create_ips($ips, $v6);
        if (CGSecureHelper::merge_file($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS), $current, $cgFile, $rejips)) {
            return Text::_('CGSECURE_ADD_IP_HTACCESS');
        } else {
            return 'err : '.Text::_('CGSECURE_ADD_IP_HTACCESS_ERROR');
        }
    }
    // add CG Secure information in .htaccess file
    private function addFamilyIPSHTAccess($v6 = false)
    {
        $serverConfigFile = $this->getServerConfigFile(self::SERVER_CONFIG_FILE_HTACCESS);
        if (!$serverConfigFile) { // no .htaccess file
            return Text::_('CGSECURE_NO_HTACCESS');
        }
        $current = $this->read_current_noip($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
        $cgFile = '';
        $ips = CGSecureHelper::get_reject_family_list();
        $rejips = CGSecureHelper::create_ips($ips, $v6);
        if (CGSecureHelper::merge_file($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS), $current, $cgFile, $rejips)) {
            return Text::_('CGSECURE_ADD_IP_HTACCESS');
        } else {
            return 'err : '.Text::_('CGSECURE_ADD_IP_HTACCESS_ERROR');
        }
    }

    // add IP V6 information in .htaccess file
    private function addIPSV6HTAccess($v6 = true)
    {
        $serverConfigFile = $this->getServerConfigFile(self::SERVER_CONFIG_FILE_HTACCESS);
        if (!$serverConfigFile) { // no .htaccess file
            return Text::_('CGSECURE_NO_HTACCESS');
        }
        $current = $this->read_current_noip($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
        $cgFile = '';
        $ips = CGSecureHelper::get_reject_onerror_list();
        $rejips = CGSecureHelper::create_ips($ips, $v6);
        if (CGSecureHelper::merge_file($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS), $current, $cgFile, $rejips)) {
            return Text::_('CGSECURE_ADD_IP_HTACCESS');
        } else {
            return 'err : '.Text::_('CGSECURE_ADD_IP_HTACCESS_ERROR');
        }
    }
    // delete CG Secure information in .htaccess file
    private function deleteIPSHTAccess()
    {
        $serverConfigFile = $this->getServerConfigFile(self::SERVER_CONFIG_FILE_HTACCESS);
        if (!$serverConfigFile) { // no .htaccess file
            return Text::_('CGSECURE_NO_HTACCESS');
        }
        $current = $this->read_current_noip($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
        $cgFile = '';
        $rejips = '';
        if (CGSecureHelper::merge_file($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS), $current, $cgFile, $rejips)) {
            return Text::_('CGSECURE_DEL_IP_HTACCESS');
        } else {
            return 'err : '.Text::_('CGSECURE_DEL_IP_HTACCESS_ERROR');
        }
    }
    // delete CG Secure information in .htaccess file
    private function deleteAIHTAccess()
    {
        $serverConfigFile = $this->getServerConfigFile(self::SERVER_CONFIG_FILE_HTACCESS);
        if (!$serverConfigFile) { // no .htaccess file
            return Text::_('CGSECURE_NO_HTACCESS');
        }
        $current = $this->read_current_noai($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
        $cgFile = '';
        $rejips = '';
        if (CGSecureHelper::merge_file($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS), $current, $cgFile, $rejips, '')) {
            return Text::_('CGSECURE_DEL_AI_HTACCESS');
        } else {
            return 'err : '.Text::_('CGSECURE_DEL_AI_HTACCESS_ERROR');
        }
    }
    // delete CG Secure information in .htaccess file
    private function addAIHTAccess()
    {
        $serverConfigFile = $this->getServerConfigFile(self::SERVER_CONFIG_FILE_HTACCESS);
        if (!$serverConfigFile) { // no .htaccess file
            return Text::_('CGSECURE_NO_HTACCESS');
        }
        $current = $this->read_current_noai($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
        $cgFile = '';
        $rejips = '';
        $this->config  = $this->getParams();
        $ia = $this->read_cgfile(JPATH_ROOT.self::CGPATH .'/txt/cgaccess_ai.txt');
        if (CGSecureHelper::merge_file($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS), $current, $cgFile, $rejips, '', $ia)) {
            return Text::_('CGSECURE_ADD_AI_HTACCESS');
        } else {
            return 'err : '.Text::_('CGSECURE_ADD_AI_HTACCESS_ERROR');
        }
    }
    // delete CG Secure information in .htaccess file
    private function deleteHotlinkHTAccess()
    {
        $serverConfigFile = $this->getServerConfigFile(self::SERVER_CONFIG_FILE_HTACCESS);
        if (!$serverConfigFile) { // no .htaccess file
            return Text::_('CGSECURE_NO_HTACCESS');
        }
        $current = $this->read_current_nohotlink($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
        $cgFile = '';
        $rejips = '';
        if (CGSecureHelper::merge_file($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS), $current, $cgFile, $rejips, '')) {
            return Text::_('CGSECURE_DEL_HOTLINK_HTACCESS');
        } else {
            return 'err : '.Text::_('CGSECURE_DEL_HOTLINK_HTACCESS_ERROR');
        }
    }
    // delete CG Secure information in .htaccess file
    private function addHotlinkHTAccess()
    {
        $serverConfigFile = $this->getServerConfigFile(self::SERVER_CONFIG_FILE_HTACCESS);
        if (!$serverConfigFile) { // no .htaccess file
            return Text::_('CGSECURE_NO_HTACCESS');
        }
        $current = $this->read_current_nohotlink($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
        $cgFile = '';
        $rejips = '';
        $this->config  = $this->getParams();
        $hotlink = $this->read_cgfile(JPATH_ROOT.self::CGPATH .'/txt/cgaccess_hotlink.txt');
        if (CGSecureHelper::merge_file($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS), $current, $cgFile, $rejips, '', $hotlink)) {
            return Text::_('CGSECURE_ADD_HOTLINK_HTACCESS');
        } else {
            return 'err : '.Text::_('CGSECURE_ADD_HOTLINK_HTACCESS_ERROR');
        }
    }
    // delete CG Secure information in .htaccess file
    private function deleteMatomoHTAccess()
    {
        $serverConfigFile = $this->getServerConfigFile(self::SERVER_CONFIG_FILE_HTACCESS);
        if (!$serverConfigFile) { // no .htaccess file
            return Text::_('CGSECURE_NO_HTACCESS');
        }
        $current = $this->read_current_nomatomo($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
        $cgFile = '';
        $rejips = '';
        if (CGSecureHelper::merge_file($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS), $current, $cgFile, $rejips, '')) {
            return Text::_('CGSECURE_DEL_MATOMO_HTACCESS');
        } else {
            return 'err : '.Text::_('CGSECURE_DEL_MATOMO_HTACCESS_ERROR');
        }
    }
    // delete CG Secure information in .htaccess file
    private function addMatomoHTAccess()
    {
        $file = JPATH_ROOT.self::CGPATH .'/txt/spammers.txt';
        if (!is_file($file)) {// file missing
            return;
        }
        $hash = hash_file('sha256', $file);
        $serverConfigFile = $this->getServerConfigFile(self::SERVER_CONFIG_FILE_HTACCESS);
        if (!$serverConfigFile) { // no .htaccess file
            return Text::_('CGSECURE_NO_HTACCESS');
        }
        $current = $this->read_current_nomatomo($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
        $this->config  = $this->getParams();
        $matomo = $file;
        $current = $this->replace_matomo($this->getServerConfigFilePath('.htaccess'), $matomo, $hash);

        if (CGSecureHelper::merge_file($this->getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS), $current, '', '', '')) {
            return Text::_('CGSECURE_ADD_MATOMO_HTACCESS');
        } else {
            return 'err : '.Text::_('CGSECURE_ADD_MATOMO_HTACCESS_ERROR');
        }
    }

    // start CG Secure Task to force update HTAccess File
    private function goCGSecureTask()
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true);
        $query->select('*');
        $query->from('#__scheduler_tasks');
        $query->where('type = ' . $db->quote('cgsecure'));
        $query->where('state = 1');
        $query->setLimit(1);
        $db->setQuery($query);
        $found = $db->loadAssoc();
        if (!$found) {// not found in db => exit
            return;
        }
        $task = new TaskModel(array('ignore_request' => true));
        $table = $task->getTable();
        $data = $found;
        $nextExec = Factory::getDate('now');
        $data['next_execution'] = $nextExec->toSql();
        $table->save($data);
        return true;
    }
    // add CG Secure information from .htaccess file
    private function addHTAccess()
    {
        return CGSecureHelper::forceHTAccess(true);
    }
    // copy CG Secure information in .htaccess from images, media, files, administrator directories
    private function protectdirs()
    {
        return CGSecureHelper::protectotherdirs();
    }
    // remove CG Secure information in .htaccess from images, media, files, administrator directories
    private function unprotectdirs()
    {
        $dest = JPATH_ROOT.'/images/.htaccess';
        if (is_file($dest)) {
            File::delete($dest);
        }
        $dest = JPATH_ROOT.'/media/.htaccess';
        if (is_file($dest)) {
            File::delete($dest);
        }
        if (is_dir(JPATH_ROOT.'/files')) {// Joomla 5.3.0 : new directory
            $dest = JPATH_ROOT.'/files/.htaccess';
            if (is_file($dest)) {
                File::delete($dest);
            }
        }
        $dest = JPATH_ROOT.'/administrator/.htaccess';
        if (is_file($dest)) {
            $current = $this->read_current($dest);
            if (!$current) {// empty : remove it
                File::delete($dest);
            } else { // not empty : save it without CG SSecure infos
                CGSecureHelper::merge_file($dest, $current, '', '');
            }
        }
    }
    // add Bad robots blocking
    // - add lines in robots.txt files if it exists, or copy default robots.txt file
    // - create cg_no_robots dir
    private function addRobots()
    {
        $filename = "robots.txt";
        $serverConfigFile = $this->getServerConfigFile($filename);
        if (!$serverConfigFile) { // no robots.txt file : copy default robots.txt to root dir
            $source = JPATH_ROOT.self::CGPATH .'/txt/robots.txt';
            $dest = $this->getServerConfigFilePath($filename);
            if (!copy($source, $dest)) {
                return 'err : '.Text::_('CGSECURE_ADD_ROBOTS_ERROR');
            }
        }
        $source = $this->getServerConfigFilePath($filename);
        $dest = JPATH_ROOT.self::CGPATH .'/backup/robots.av'.gmdate('Ymd-His', time());
        if (!copy($source, $dest)) {
            return 'err : '.Text::_('CGSECURE_SAVE_ROBOTS_ERROR');
        }
        $current = $this->read_current($this->getServerConfigFilePath($filename));
        $cgFile = $this->read_cgfile(JPATH_ROOT.self::CGPATH .'/txt/cgrobots.txt');
        if (!CGSecureHelper::merge_file($this->getServerConfigFilePath($filename), $current, $cgFile, '')) {
            return 'err : '.Text::_('CGSECURE_ADD_ROBOTS_INSERT_ERROR');
        }
        // copy cg_no_robot folder to root*
        $source = JPATH_ROOT.self::CGPATH .'/cg_no_robot';
        $dest = JPATH_ROOT.'/cg_no_robot';
        // jimport('joomla.filesystem.folder');
        try { // delete cg_no_robot folder if exists
            Folder::delete($dest);
        } catch (\Exception $e) {// ignore error
        }
        try {
            Folder::copy($source, $dest);
        } catch (\Exception $e) {
            return 'err : '.Text::_('CGSECURE_ADD_ROBOTS_ERR');
        }
        $source = JPATH_ROOT.'/cg_no_robot/index.txt';
        $dest = JPATH_ROOT.'/cg_no_robot/index.php';
        if (is_file($dest)) {
            File::delete($dest);
        } // remove index.php file if present
        if (!rename($source, $dest)) {
            return 'err : '.Text::_('CGSECURE_ADD_ROBOTS_ERR');
        }

        return Text::_('CGSECURE_ADD_ROBOTS');
    }
    // delete CG Secure information in robots.txt file
    private function delRobots()
    {
        $filename = "robots.txt";
        $serverConfigFile = $this->getServerConfigFile($filename);
        if (!$serverConfigFile) { // no robots.txt file
            return Text::_('CGSECURE_NO_ROBOTS');
        }
        $current = $this->read_current($this->getServerConfigFilePath($filename));
        $cgFile = '';
        $rejips = '';
        if (!CGSecureHelper::merge_file($this->getServerConfigFilePath($filename), $current, $cgFile, $rejips)) {
            return  'err : '.Text::_('CGSECURE_DEL_ROBOTS_ERROR');
        }
        $dest = JPATH_ROOT.'/cg_no_robot';
        try {
            Folder::delete($dest);
        } catch (\Exception $e) {
            return 'err : '.Text::_('CGSECURE_DEL_ROBOTS_ERROR');
        }
        return Text::_('CGSECURE_DEL_ROBOTS');

    }
    // read current .htaccess file and remove CG lines
    private function read_current(String $afile)
    {
        return CGSecureHelper::empty_current($afile);
    }
    // read current .htaccess file and remove IP lines
    private function read_current_noip(String $afile)
    {
        $readBuffer = file($afile, FILE_IGNORE_NEW_LINES);
        $outBuffer = '';
        if (!$readBuffer) {// `file` couldn't read the htaccess we can't do anything at this point
            return '';
        }
        $cgLines = false;
        foreach ($readBuffer as $id => $line) {
            if ($line === '#------------------------CG SECURE IP LIST BEGIN---------------------') {
                $cgLines = true;
                continue;
            }
            if ($line === '#------------------------CG SECURE IP LIST END--------------------') {
                $cgLines = false;
                continue;
            }
            if ($cgLines) {
                // When we are between our makers all content should be removed
                continue;
            }
            $outBuffer .= $line . PHP_EOL;
        }
        return $outBuffer;
    }
    // read current .htaccess file and remove AI lines
    private function read_current_noai(String $afile)
    {
        $readBuffer = file($afile, FILE_IGNORE_NEW_LINES);
        $outBuffer = '';
        if (!$readBuffer) {// `file` couldn't read the htaccess we can't do anything at this point
            return '';
        }
        $cgLines = false;
        foreach ($readBuffer as $id => $line) {
            if ($line === '#------------------------CG SECURE IA BOTS BEGIN---------------------') {
                $cgLines = true;
                continue;
            }
            if ($line === '#------------------------CG SECURE IA BOTS END---------------------') {
                $cgLines = false;
                continue;
            }
            if ($cgLines) {
                // When we are between our makers all content should be removed
                continue;
            }
            $outBuffer .= $line . PHP_EOL;
        }
        return $outBuffer;
    }
    // read current .htaccess file and remove hotlink lines
    private function read_current_nohotlink(String $afile)
    {
        $readBuffer = file($afile, FILE_IGNORE_NEW_LINES);
        $outBuffer = '';
        if (!$readBuffer) {// `file` couldn't read the htaccess we can't do anything at this point
            return '';
        }
        $cgLines = false;
        foreach ($readBuffer as $id => $line) {
            if ($line === '#------------------------CG SECURE HOTLINK BEGIN---------------------') {
                $cgLines = true;
                continue;
            }
            if ($line === '#------------------------CG SECURE HOTLINK END---------------------') {
                $cgLines = false;
                continue;
            }
            if ($cgLines) {
                // When we are between our makers all content should be removed
                continue;
            }
            $outBuffer .= $line . PHP_EOL;
        }
        return $outBuffer;
    }
    // read current .htaccess file and remove matomo lines
    private function read_current_nomatomo(String $afile)
    {
        $readBuffer = file($afile, FILE_IGNORE_NEW_LINES);
        $outBuffer = '';
        if (!$readBuffer) {// `file` couldn't read the htaccess we can't do anything at this point
            return '';
        }
        $cgLines = false;
        foreach ($readBuffer as $id => $line) {
            if ($line === '#------MATOMO') {
                $cgLines = true;
                $outBuffer .= $line . PHP_EOL; // keep line
                continue;
            }
            if ($line === '#------END MATOMO') {
                $cgLines = false;
                $outBuffer .= $line . PHP_EOL; // keep line
                continue;
            }
            if ($cgLines) {
                // When we are between our makers all content should be removed
                continue;
            }
            $outBuffer .= $line . PHP_EOL;
        }
        return $outBuffer;
    }
    private function read_cgfile(String $afile)
    {

        $outBuffer = CGSecureHelper::read_cgfile($afile);

        return $outBuffer;
    }
    private function getServerConfigFile(String $file): String
    {
        return CGSecureHelper::getServerConfigFile($file);
    }
    private function getServerConfigFilePath(String $file): String
    {
        return CGSecureHelper::getServerConfigFilePath($file);
    }
    private function getParams()
    {
        $table = Factory::getApplication()->bootComponent('com_cgsecure')->getMVCFactory()->createTable('Config');
        $params = json_decode($table->getSecureParams()->params);
        return $params;

    }
    // read current .htaccess file and remove CG lines
    private function replace_matomo(String $htaccess, String $matomo, String $hash)
    {
        $readBuffer = file($htaccess, FILE_IGNORE_NEW_LINES);
        $outBuffer = '';
        if (!$readBuffer) {// `file` couldn't read the htaccess we can't do anything at this point
            return '';
        }
        $cgLines = false;
        foreach ($readBuffer as $id => $line) {
            if ($line === '#------MATOMO') {
                $outBuffer .= $line . PHP_EOL;
                $date = HTMLHelper::date(time(), 'Y-m-d H:i:s');
                $outBuffer .= '#----> hash '.$hash.',updated '.$date . PHP_EOL;
                $cgLines = true;
                continue;
            }
            if ($line === '#------END MATOMO') {
                $outBuffer = $this->merge_matomo($outBuffer, $matomo);
                $outBuffer .= $line . PHP_EOL;
                $cgLines = false;
                continue;
            }
            if ($cgLines) {
                // When we are between our makers all content should be removed
                continue;
            }
            $outBuffer .= $line . PHP_EOL;
        }
        return $outBuffer;
    }
    private function merge_matomo(String $buffer, String $matomo)
    {
        $readBuffer = file($matomo, FILE_IGNORE_NEW_LINES);
        if (!$readBuffer) {// `file` couldn't read the htaccess we can't do anything at this point
            return '';
        }
        $oneline = '';
        $i = 0;
        foreach ($readBuffer as $id => $line) {
            if ($i > 20) { // write one line
                $buffer .= $oneline .') [NC,OR]'. PHP_EOL;
                $oneline = "";
                $i = 0;
            }
            if ($oneline == "") {
                $oneline = "RewriteCond %{HTTP_REFERER} (";
            }
            if ($i > 0) {
                $oneline .= '|';
            }
            $oneline .= trim($line);
            $i++;
        }
        if ($i > 0) { // write last line
            $buffer .= $oneline .') [NC,OR]'. PHP_EOL;
        }
        return $buffer;
    }
    private function addHTAccessInFolder(String $folder)
    {
        $dest = JPATH_ROOT.'/'.$folder.'/.htaccess';
        if (is_file($dest)) {
            File::delete($dest);
        }
        // check in parameters if a custom version is available
        $out = "";
        foreach ($this->config->folderspecif as $onefolder) {
            if ($onefolder->folder == $folder) {
                $out = $onefolder->foldertxt;
                File::write($dest, $out);
            }
        }
        if (!$out) {// no custom version, take default
            $source = JPATH_ROOT.self::CGPATH .'/txt/cgaccess_'.$folder.'.txt';
            if (!is_file($source)) {
                $source = JPATH_ROOT.self::CGPATH .'/txt/cgaccess_nophp.txt';
            }
            if (is_file($dest)) {
                File::delete($dest);
            }
            if (!copy($source, $dest)) {
                return 'err : ' . Text::_('CGSECURE_PROTECTDIRS_ERROR');
            }
        }
        $out = self::read_cgfile($dest);
        File::write($dest, $out);
        return 'ok';
    }
    private function removeHTAccessFromFolder(String $folder)
    {
        $dest = JPATH_ROOT.'/'.$folder.'/.htaccess';
        if (is_file($dest)) {
            File::delete($dest);
        }
        return 'ok';
    }
    private function getFolderSpecif(String $folder)
    {
        if (isset($this->config->folderspecif) && $this->config->folderspecif) {
            foreach ($this->config->folderspecif as $one) {
                if ($one->folder == $folder) {
                    return $one->folderspeciftxt;
                }
            }
        }
        // not found in db => get default htaccess file
        $source = JPATH_ROOT.self::CGPATH .'/txt/cgaccess_'.$folder.'.txt';
        if (!is_file($source)) {
            $source = JPATH_ROOT.self::CGPATH .'/txt/cgaccess_nophp.txt';
        }
        $readBuffer = file($source, FILE_IGNORE_NEW_LINES);
        $outBuffer = "";
        foreach ($readBuffer as $line) {
            $outBuffer .= $line . PHP_EOL;
        }
        return $outBuffer;
    }
    private function updateFolderSpecif()
    {
        $model = $this->getModel();
        $form = $model->getForm();
        $data = $form->getData();
        $app = Factory::getApplication();
        $input = $app->getInput()->getVar('jform', [], 'post', 'array');
        $specifs = $input['folderspecif'];
        $config = $this->getParams();
        $oldspecifs = $config->folderspecif;

    }
}
