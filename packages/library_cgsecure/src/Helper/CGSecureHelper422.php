<?php
/**
 * @component CG Secure
 * @license https://www.gnu.org/licenses/gpl-3.0.html GNU/GPL
 * @copyright (c) 2026 ConseilGouz. All Rights Reserved.
 * @author ConseilGouz
**/

namespace ConseilGouz\CGSecure\Helper;

defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Utilities\IpHelper;

class CGSecureHelper422
{
    protected static Bool $blockipv6;
    public const CGPATH = '/media/com_cgsecure';
    public const SERVER_CONFIG_FILE_HTACCESS = '.htaccess';
    public const SERVER_CONFIG_FILE_NONE = '';
    public static $default_folders = ["api","cli","components","files","images","includes","language","layouts","libraries","media","plugins","templates"];
    // get CG Secure params
    public static function getParams()
    {
        static $_cgparams;
        if (!isset($_cgparams)) {
            $db      = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true);
            $query->select('*')
                ->from($db->quoteName('#__cgsecure_config'));
            $db->setQuery($query);
            try {
                $_cgparams = $db->loadObject();
            } catch (\RuntimeException $e) {
                return array();
            }
            if ($_cgparams && isset($_cgparams->params)) {
                $_cgparams = json_decode($_cgparams->params);
            } else {
                $_cgparams = [];
            }
        }
        return $_cgparams;
    }
    // update config record
    public static function updateParams($params)
    {
        $table = Factory::getApplication()->bootComponent('com_cgsecure')->getMVCFactory()->createTable('Config');
        $table->updateSecureParams(json_encode($params));
    }
    // check brute force
    public static function getLatest_ips(String $ip): Bool
    {
        $latest_ips = [];
        // read latest_ips file
        $file = JPATH_ROOT . '/media/com_cgsecure/backup/latest_ips.txt';
        $readBuffer = file($file, FILE_IGNORE_NEW_LINES);
        foreach ($readBuffer as $id => $line) {
            $latest_ips[] = $line;
        }
        // check if present
        if (self::whiteList($ip)) {
            return false;
        }
        if (in_array($ip, $latest_ips)) {
            return true;
        }
        $params = self::getParams();
        if ($params->blockip == 2) {// family
            $splip = explode('.', $ip);
            if (count($splip) > 2) { // IP V4
                $family = $splip[0].'.'.$splip[1];
                if (in_array($family, $latest_ips)) {
                    return true; // already rejected family
                }
                if (count($latest_ips) > 0) {
                    $last = $latest_ips[count($latest_ips) - 1]; // last rejected IP
                    $spllast = explode('.', $last);
                    if ($spllast[0].'.'.$spllast[1] == $family) { // same family ?
                        $ip = $family; // reject it
                    }
                }
            }
            $splip = explode(':', $ip); // IP V6
            if (count($splip) > 2) {
                $family = $splip[0].':'.$splip[1].':'. $splip[2];
                if (in_array($family, $latest_ips) ||
                    in_array($family.'::/64', $latest_ips)) {
                    return true; // already rejected family
                }
                if (count($latest_ips) > 0) {
                    $last = $latest_ips[count($latest_ips) - 1]; // last rejected IP
                    $spllast = explode(':', $last);
                    if ($spllast[0].':'.$spllast[1].':'.$spllast[2] == $family) { // same family ?
                        $ip = $family.'::/64'; // reject it
                    }
                }
            }

        }
        $latest_ips[] = $ip;
        if (count($latest_ips) > 20) {
            array_shift($latest_ips);
        }
        $out = '';
        foreach ($latest_ips as $val) {
            $out .= $val.PHP_EOL;
        }
        // not in file yet : store it
        if (is_readable($file)) {
            // Write the htaccess using the Frameworks File Class
            File::write($file, $out);
        }
        return false;
    }
    //
    public static function deleteLatest_ips(String $ip): Bool
    {
        $latest_ips = [];
        // read latest_ips file
        $file = JPATH_ROOT . '/media/com_cgsecure/backup/latest_ips.txt';
        $readBuffer = file($file, FILE_IGNORE_NEW_LINES);
        foreach ($readBuffer as $id => $line) {
            $latest_ips[] = $line;
        }
        // check if present
        if (self::whiteList($ip)) {
            return false;
        }
        if (!in_array($ip, $latest_ips)) {
            return true;
        }
        $out = '';
        foreach ($latest_ips as $val) {
            if ($val == $ip) {
                continue;
            } // ignore it
            $out .= $val.PHP_EOL;
        }
        // not in file yet : store it
        // Write the htaccess using the Frameworks File Class
        File::write($file, $out);
        return true;
    }
    // check brute force : latest rejected ai bots
    public static function getLatest_ais(String $agent): Bool
    {
        $latest_ais = [];
        // read latest_ips file
        $file = JPATH_ROOT . '/media/com_cgsecure/backup/latest_ais.txt';
        if (is_file($file)) {
            $readBuffer = file($file, FILE_IGNORE_NEW_LINES);
            foreach ($readBuffer as $id => $line) {
                $latest_ais[] = $line;
            }
        }
        if (in_array(strtolower(trim($agent, '._-=')), $latest_ais)) {
            return true;
        }
        $latest_ais[] = strtolower(trim($agent, '._-='));
        if (count($latest_ais) > 20) {
            array_shift($latest_ais);
        }
        $out = '';
        foreach ($latest_ais as $val) {
            $out .= $val.PHP_EOL;
        }
        // Write the htaccess using the Frameworks File Class
        File::write($file, $out);
        return false;
    }
    // Check IP in whitelist or local
    public static function whiteList($ip = null): Bool
    {
        if (!$ip) {
            $ip = IpHelper::getIp();
        }
        $params = self::getParams();
        $whitelist = $params->whitelist;
        $whitelist = str_replace(" ", "", $whitelist); // remove any space
        $whitelist = preg_replace("/(?![a-fA-F0-9.,:]])/", "", $whitelist); // remove unwanted characters
        $arr_whitelist = explode(',', $whitelist);
        if (in_array($ip, $arr_whitelist) || ($ip == '::1') || ($ip == '127.0.0.1')) { // dans liste ou local
            return true;
        }
        return false;
    }
    // Get All Rejected IPs list
    public static function get_rejected(): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true);
        $query->select($db->quoteName('ip'))
                ->from($db->quoteName('#__cg_rejected_ip'));
        $db->setQuery($query);
        try {
            $list = $db->loadColumn();
        } catch (\RuntimeException $e) {
            return array();
        }
        return $list;
    }
    // Get HTAccess Rejected IPs list
    // if consecutive ips started with 2 same numbers, point separated, consider them as a family
    public static function get_reject_family_list()
    {
        $list = self::get_reject_onerror_list('id DESC');
        $last = "";
        $new = [];
        $families = [];
        foreach ($list as $one) {
            if (!$last) {
                $last = $one;
                continue;
            }
            $spllast = explode('.', $last);
            $splone = explode('.', $one);
            if (count($splone) > 2) { // IP V4
                if (in_array($splone[0].'.'.$splone[1], $families)) {
                    continue;
                }
                if (count($spllast) > 1) {
                    if (($spllast[0] == $splone[0]) && ($spllast[1] == $splone[1])) {
                        // same ip family
                        $families[] = $splone[0].'.'.$splone[1];
                        continue;
                    }
                }
            }
            $spllast = explode(':', $last);
            $splone = explode(':', $one);
            if (count($splone) > 2) { // IP V6
                if (in_array($splone[0].':'.$splone[1].':'.$splone[2], $families)) {
                    continue;
                }
                if (count($spllast) > 3) {
                    if (($spllast[0] == $splone[0]) && ($spllast[1] == $splone[1]) && ($spllast[2] == $splone[2])) {
                        // same ip family
                        $families[] = $splone[0].':'.$splone[1].':'.$splone[2].'::/64';
                        continue;
                    }
                }
            }
            $new[] = $last;
            $last = $one;
        }
        $new[] = $last; // last element
        $arr = array_merge($new, $families);
        asort($arr, SORT_NATURAL);
        $fam = "";
        $final = [];
        foreach ($arr as $key => $one) {
            $splone = explode('.', $one);
            if (count($splone) > 1) { // IP V4
                if (count($splone) == 2) {// family V4
                    $fam = $one;
                    $final[] = $one;
                    continue;
                }
                if (!$fam) {
                    $final[] = $one;
                    continue;
                }
                $splfam = explode('.', $fam);
                if (count($splfam) > 1 && ($splfam[0] == $splone[0]) && ($splfam[1] == $splone[1])) {
                    continue;
                }
            }
            // IP V6
            $splone = explode(':', $one);
            if (count($splone) > 1) { // IP V6
                if ($splone[count($splone) - 1] == '/64') {// family V6
                    $fam = $one;
                    if (in_array($one, $final)) {// already in table
                        continue;
                    }
                    $final[] = $one;
                    continue;
                }
                if (!$fam) {
                    $final[] = $one;
                    continue;
                }
                $splfam = explode(':', $fam);
                if (count($splfam) > 1 && ($splfam[0] == $splone[0]) && ($splfam[1] == $splone[1]) && ($splfam[2] == $splone[2])) {
                    continue;
                }
            }
            $fam = "";
            $final[] = $one;
        }
        return $final;
    }

    // Get HTAccess Rejected IPs list
    public static function get_reject_onerror_list(String $order = 'ip ASC'): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $where = " errtype LIKE 'e'";
        $query = $db->getQuery(true);
        $query->select($db->quoteName('ip'))
                ->from($db->quoteName('#__cg_rejected_ip'))
                ->where($where)
                ->order($order);
        $db->setQuery($query);
        try {
            $list = $db->loadColumn();
        } catch (\RuntimeException $e) {
            return array();
        }
        return $list;
    }

    public static function create_ips(array $list, $v6 = false): String
    {
        $ret = "#------------------------CG SECURE IP LIST BEGIN---------------------". PHP_EOL;
        $ret .= "#Type serveur : ".$_SERVER['SERVER_SOFTWARE']. PHP_EOL;
        $ret .= "<IfModule mod_authz_core.c>".PHP_EOL;
        $ret .= "<RequireAll>". PHP_EOL;
        $ret .= "Require all granted". PHP_EOL;
        foreach ($list as $key => $ip) {
            if ((strpos($ip, ':') !== false) && !$v6) {// IPV6 : ignore it : bug in OVH/APACH
                continue;
            }
            $ret .= "require not ip ".$ip.PHP_EOL;
        }
        $ret .= "</RequireAll>". PHP_EOL;
        $ret .= "</IfModule>".PHP_EOL;
        $ret .= '#------------------------CG SECURE IP LIST END--------------------'. PHP_EOL;
        return $ret;
    }

    public static function read_cgfile(String $afile): String
    {
        $readBuffer = file($afile, FILE_IGNORE_NEW_LINES);
        $config  = self::getParams();
        $security =	$config->security;
        if ($config->multi == '1') {// site multi-adresse
            $server = '('.str_replace(',', '|', $config->get('multisite', '')).')';
            $dir = "";
        } elseif ($config->subdir == '1') { // site in subdir ?
            $server = $_SERVER['SERVER_NAME'];
            $dir = "/".$config->subdirsite;
        } else {
            $server = $_SERVER['SERVER_NAME'];
            $dir = "";
        }
        $sitename = str_replace('.', '\.', $server);
        $sitename = str_replace('www\.', '', $sitename); // remove www

        $outBuffer = '';
        if (!$readBuffer) {// `file` couldn't read the htaccess we can't do anything at this point
            return '';
        }
        foreach ($readBuffer as $id => $line) {
            if (strpos($line, '??site??') !== false) {
                $line = str_replace('??site??', $sitename, $line);
            }
            if (strpos($line, '??dir??') !== false) {
                $line = str_replace('??dir??', $dir, $line);
            }
            if (strpos($line, '??security??') !== false) {
                $line = str_replace('??security??', $security, $line);
            }
            if (strpos($line, '??uri??') !== false) {
                $line = str_replace('??uri??', Uri::root(), $line);
            }
            if (strpos($line, '??search??') !== false) {
                $menu = self::get_search_menu();
                $line = str_replace('??search??', $menu, $line);
            }
            $outBuffer .= $line . PHP_EOL;
        }
        return $outBuffer;
    }
    // get current ips from .htaccess file
    public static function get_current_ips(String $afile)
    {
        $readBuffer = file($afile, FILE_IGNORE_NEW_LINES);
        $outBuffer = '';
        if (!$readBuffer) {// `file` couldn't read the htaccess we can't do anything at this point
            return '';
        }
        $cgLines = false;
        foreach ($readBuffer as $id => $line) {
            if (($line === '#------------------------CG SECURE IP LIST BEGIN---------------------') && ($outBuffer == '')) {
                $cgLines = true;
            }
            if (($line === '#------------------------CG SECURE IP LIST END--------------------') && $cgLines) {
                $cgLines = false;
                $outBuffer .= $line . PHP_EOL;
            }
            if (!$cgLines) {
                // remove everything outsite the markers
                continue;
            }
            $outBuffer .= $line . PHP_EOL;
        }
        return $outBuffer;
    }
    // read current .htaccess file and remove CG lines
    public static function empty_current(String $afile): String
    {
        $readBuffer = file($afile, FILE_IGNORE_NEW_LINES);
        $outBuffer = '';
        if (!$readBuffer) {// `file` couldn't read the htaccess we can't do anything at this point
            return '';
        }
        $cgLines = false;
        foreach ($readBuffer as $id => $line) {
            if (strpos($line, 'CG SECURE HTACCESS BEGIN') !== false) {
                $cgLines = true;
                continue;
            }
            if (strpos($line, 'CG SECURE HTACCESS END') !== false) {
                $cgLines = false;
                continue;
            }
            if ($line === '#------------------------CG SECURE IP LIST BEGIN---------------------') {
                $cgLines = true;
                continue;
            }
            if ($line === '#------------------------CG SECURE IP LIST END--------------------') {
                $cgLines = false;
                continue;
            }
            if ($line === '#------------------------CG SECURE BAD ROBOTS BEGIN---------------------') {
                $cgLines = true;
                continue;
            }
            if ($line === '#------------------------CG SECURE BAD ROBOTS END---------------------') {
                $cgLines = false;
                continue;
            }
            if ($line === '#------------------------CG SECURE SPECIFIC CODE BEGIN------------------------') {
                $cgLines = true;
                continue;
            }
            if ($line === '#------------------------CG SECURE SPECIFIC CODE END------------------------') {
                $cgLines = false;
                continue;
            }
            if ($line === '#------------------------CG SECURE IA BOTS BEGIN---------------------') {
                $cgLines = true;
                continue;
            }
            if ($line === '#------------------------CG SECURE IA BOTS END---------------------') {
                $cgLines = false;
                continue;
            }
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
    // remove CG lines from htaccess not on root
    public static function empty_other(String $afile): String
    {
        $readBuffer = file($afile, FILE_IGNORE_NEW_LINES);
        $outBuffer = '';
        if (!$readBuffer) {// `file` couldn't read the htaccess we can't do anything at this point
            return '';
        }
        $cgLines = false;
        foreach ($readBuffer as $id => $line) {
            if (strpos($line, 'CG SECURE HTACCESS BEGIN') !== false) {
                $cgLines = true;
                continue;
            }
            if (strpos($line, 'CG SECURE HTACCESS END') !== false) {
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
    public static function merge_file(String $file, String $current, String $cgFile, String $rejips, $specific = '', $ai = '', $hotlink = ''): String|Bool
    {
        $pathToFile  = $file;
        if (file_exists($pathToFile)) {
            if (is_readable($pathToFile)) {
                $records = $rejips.$specific.$cgFile.$ai.$hotlink.$current; // pour éviter les conflits, on se met devant....
                // Write the htaccess using the Frameworks File Class
                $bool = File::write($pathToFile, $records);
                if ($bool) {
                    if (self::check_site()) {
                        return $bool;
                    } else {
                        return false;
                    }
                }
            }
        }
        return Text::_('CGSECURE_MERGE_ERROR');
        ;
    }
    // Force recreate HTACCESS -----------------------------------------------
    public static function forceHTAccess($json = false)
    {
        $serverConfigFile = self::getServerConfigFile(self::SERVER_CONFIG_FILE_HTACCESS);
        if (!$serverConfigFile) { // no .htaccess file : copy default htaccess.txt as .htaccess
            $source = JPATH_ROOT.self::CGPATH .'/txt/htaccess.txt';
            $dest = self::getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS);
            if (!copy($source, $dest)) {
                if ($json) {
                    return 'err : '.Text::_('CGSECURE_ADD_HTACCESS_ERROR');
                } else {
                    return Factory::getApplication()->enqueueMessage('CGSECURE : add HTACCESS error');
                }
            }
        }
        // save htaccess file before adding CG Secure lines
        $source = self::getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS);
        $dest = JPATH_ROOT.self::CGPATH .'/backup/htaccess.av'.gmdate('Ymd-His', time());
        if (!copy($source, $dest)) {
            if ($json) {
                return 'err : '.Text::_('CGSECURE_SAVE_HTACCESS_ERROR');
            } else {
                return Factory::getApplication()->enqueueMessage('CGSECURE : save HTACCESS error');
            }
        }
        $config  = self::getParams();
        $v6 = isset($config->blockipv6) && $config->blockipv6 == 1;
        $current = self::empty_current(self::getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS));
        $rejips = "";
        if ($config->blockip == 1) {
            $hackers = self::get_rejected();
            $rejips = self::create_ips($hackers, $v6);
        } elseif ($config->blockip == 2) {// family
            $hackers = self::get_reject_family_list();
            $rejips = self::create_ips($hackers, $v6);
        }
        if (file_exists(JPATH_ROOT.self::CGPATH .'/txt/custom.txt')) { // custom file exists : use it
            $cgFile = self::read_cgfile(JPATH_ROOT.self::CGPATH .'/txt/custom.txt');
        } else { // no custom file : use cgaccess.txt file
            $cgFile = self::read_cgfile(JPATH_ROOT.self::CGPATH .'/txt/cgaccess.txt');
        }
        $cgAI = "";
        if (isset($config->blockai) && $config->blockai) {
            $cgAI = self::read_cgfile(JPATH_ROOT.self::CGPATH .'/txt/cgaccess_ai.txt');
        }
        $specific = isset($config->specific) && $config->specific;
        if ($specific) {
            $specific  = '#------------------------CG SECURE SPECIFIC CODE BEGIN------------------------'.PHP_EOL.$config->specific.PHP_EOL;
            $specific .= '#------------------------CG SECURE SPECIFIC CODE END------------------------'.PHP_EOL;
        }
        $hotlink = "";
        if (isset($config->blockhotlink) && $config->blockhotlink) {
            $hotlink = self::read_cgfile(JPATH_ROOT.self::CGPATH .'/txt/cgaccess_hotlink.txt');
        }
        if (self::merge_file(self::getServerConfigFilePath(self::SERVER_CONFIG_FILE_HTACCESS), $current, $cgFile, $rejips, $specific, $cgAI, $hotlink)) {
            if ($json) {
                return Text::_('CGSECURE_ADD_HTACCESS');
            } else {
                return ; // everything OK => exit
            }
        }
        // Error : restore saved version
        copy($dest, $source);
        if ($json) {
            return 'err : '.Text::_('CGSECURE_ADD_HTACCESS_INSERT_ERROR');
        } else {
            Factory::getApplication()->enqueueMessage('CGSECURE : Error during insert');
            return;
        }
    }
    // copy CG Secure information in .htaccess from all directories
    public static function protectotherdirs($json = false)
    {
        $config  = self::getParams();
        if (!isset($config->folders)) {
            $config->folders = self::$default_folders;
            self::updateParams($config);
        }
        $listNoPHP = ['api','cli','components','files','includes','images','language','layouts','libraries','media','modules','plugins','templates'];
        foreach ($listNoPHP as $one) {
            if (array_search($one, $config->folders) === false) { // in folders list ?
                continue; // no : ignore it
            }
            $dest = JPATH_ROOT.'/'.$one.'/.htaccess';
            if (is_file($dest)) {
                File::delete($dest);
            }
            $out = "";
            if (isset($config->folderspecif) && $config->folderspecif) {
                foreach ($config->folderspecif as $onefolder) {
                    if ($onefolder->folder == $one) {
                        $out = $onefolder->foldertxt;
                        File::write($dest, $out);
                    }
                }
            }
            if (!$out) {// not found in parameters : use default file
                $source = JPATH_ROOT.self::CGPATH .'/txt/cgaccess_'.$one.'.txt';
                if (!is_file($source)) {
                    $source = JPATH_ROOT.self::CGPATH .'/txt/cgaccess_nophp.txt';
                }
                if (!copy($source, $dest)) {
                    if ($json) {
                        return 'err : ' . Text::_('CGSECURE_PROTECTDIRS_ERROR');
                    } else {
                        Factory::getApplication()->enqueueMessage('CGSECURE : add HTACCESS in '.$one.' error');
                    }
                }
            }
            // check if any variable is defined in the file and replace it
            $out = self::read_cgfile($dest);
            File::write($dest, $out);
        }
        $dest = JPATH_ROOT.'/administrator/.htaccess';
        $source = JPATH_ROOT.self::CGPATH .'/txt/cgaccess_admin.txt';
        if (!is_file($dest)) {
            copy($source, $dest);
        }
        $current = self::empty_current($dest);
        $cgFile = self::read_cgfile(JPATH_ROOT.self::CGPATH .'/txt/cgaccess_admin.txt');
        if (!self::merge_file($dest, $current, $cgFile, '')) {
            if ($json) {
                return 'err : '.Text::_('CGSECURE_ADD_ADMIN_INSERT_ERROR');
            } else {
                Factory::getApplication()->enqueueMessage('CGSECURE : add HTACCESS in administrator error');
            }
        }
        self::allowExtensions($json);
    }
    // Add specific htaccess to extensions to allow "non standard" files access
    //
    public static function allowExtensions($json)
    {
        $sourceDir = JPATH_ROOT.self::CGPATH .'/extensions';
        $dirs = scandir($sourceDir);
        foreach ($dirs as $dir) {
            if (($dir == '.') || ($dir == '..') || !is_dir(JPATH_ROOT.'/'.$dir)) {
                continue;
            }
            $type = $dir;
            $exts = scandir($sourceDir.'/'.$type);
            foreach ($exts as $ext) {
                if (($ext == '.') || ($ext == '..') || !is_dir(JPATH_ROOT.'/'.$type.'/'.$ext)) {
                    continue;
                }
                // extension is installed : copy htaccess.txt to defined folder as .htaccess
                self::recurse_copy($sourceDir.'/'.$type.'/'.$ext, JPATH_ROOT.'/'.$type.'/'.$ext);
            }
        }
    }
    // copy htaccess.txt to defined folder as .htaccess
    private static function recurse_copy(String $src, String $dst)
    {
        $dir = opendir($src);
        while (false !== ($file = readdir($dir))) {
            if (($file != '.') && ($file != '..')) {
                if (is_dir($src . '/' . $file)) {
                    self::recurse_copy($src . '/' . $file, $dst . '/' . $file);
                } elseif (is_dir($dst)) {// destination folder exists ?
                    if ($file == 'htaccess.txt') { // copy htaccess.txt as .htaccess
                        copy($src . '/' . $file, $dst . '/.htaccess');
                    }
                }
            }
        }
        closedir($dir);
    }
    // add search menu exception : accept quote in search value
    private static function get_search_menu()
    {
        $ret = 'component\/finder\/search'; // default search
        // look for search menus
        $db      = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true);
        $query->select('alias')
                ->from($db->quoteName('#__menu').' AS m')
                ->join('LEFT', $db->quoteName('#__extensions').' AS x ON x.extension_id = m.component_id')
                ->where('m.published= 1  AND x.element = '.$db->q("com_finder").' and m.client_id=0');
        $db->setQuery($query);
        try {
            $result = $db->loadObjectList();
            if (count($result)) { // search menus
                $ret = '';
                foreach ($result as $one) {
                    if ($ret != '') {
                        $ret .= '|';
                    }
                    $ret .= $one->alias;
                }
            }
        } catch (\RuntimeException $e) {
        }
        return $ret;
    }

    // check that website is still working
    public static function check_site(): Bool
    {
        $url = URI::root();
        try {
            $curl = curl_init();
            curl_setopt($curl, CURLOPT_URL, $url);
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_HEADER, 0);
            curl_setopt($curl, CURLOPT_NOBODY, 0);
            curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 0);
            curl_setopt($curl, CURLOPT_TIMEOUT, 5);
            curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
            curl_exec($curl);
            $responseCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            if ($responseCode == 500) {
                return false;
            }
            return true;
        } catch (\RuntimeException $e) {
            return false;
        }
    }

    public static function getServerConfigFile(String $file): String
    {
        if (file_exists(self::getServerConfigFilePath($file))
            && substr(strtolower($_SERVER['SERVER_SOFTWARE']), 0, 6) === 'apache') {
            return self::getServerConfigFilePath($file);
        }
        return '';
    }

    public static function getServerConfigFilePath(String $file): String
    {
        return JPATH_ROOT . DIRECTORY_SEPARATOR . $file;
    }
    public static function check_scheduler()
    {
        $time = time();
        $folder = JPATH_SITE.'/cgsecure';
        $chkfile = 'scheduler_checkfile';
        $create = false;
        $fnames = Folder::files($folder, $chkfile.'.*');
        $fname = array_pop($fnames);
        if (!$fname) { // no file : create it
            self::create_checkfile($folder, $chkfile);
            return true;
        } else { // file found : check
            $nexttime = substr($fname, -10, 10);
            if (($time > $nexttime)) { // mise a jour
                unlink($folder.'/'.$fname);
                self::create_checkfile($folder, $chkfile);
                return true;
            }
        }
        return false; // nothing to do
    }
    private static function create_checkfile(String $folder, String $chkfile)
    {
        $time = time();
        $nexttime = self::check_next_scheduler();
        $fname = $folder .'/'. $chkfile.'.'.$nexttime;
        if (!touch($fname)) {
            return;
        }
        $f = fopen($fname, 'w');
        fputs($f, 'w'.$time);
        fclose($f);
    }
    public static function check_next_scheduler()
    {
        $db  = Factory::getContainer()->get(DatabaseInterface::class);
        $time = Factory::getDate('now', 'UTC');

        $now = $time->toSql();
        $timeout   = 300;
        $threshold = (clone $time)->modify("-$timeout seconds")->toSql();
        $type = 'cgsecure';
        $query = $db->createQuery()
            // Count due tasks
            ->select($db->quoteName('a.next_execution'))
            ->from($db->quoteName('#__scheduler_tasks', 'a'))
            ->where($db->quoteName('a.state') . ' = 1')
            ->where($db->quoteName('a.type') . ' = :type')
            ->bind(':type', $type);

        $db->setQuery($query);

        $taskDetails = $db->loadObject();
        if (!$taskDetails) { // no info
            $date = new \DateTime($time);
            $date->modify('+1 day');  // check this tomorrow
            return $date->getTimestamp();
        }
        // False if we don't have due tasks, or we have locked tasks
        $date = new \DateTime($taskDetails->next_execution);
        return $date->getTimestamp();
    }
    // check task status and returns it to administrator messages page
    public static function getTaskStatus()
    {
        $params = self::getParams();
        // if (!$params->iphtaccess || $params->iphtaccess != 'task') {
        //     return '';
        //}
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select('*')
            ->from($db->qn('#__scheduler_tasks'))
            ->where($db->qn('type') . ' = '.$db->q('cgsecure'))  // automsg task
            ->where($db->quoteName('state') . '>= 0');          // enabled
        $db->setQuery($query);
        $task = $db->loadObject();
        if (!$task) {
            return "<span class='text-danger'>".Text::_('CGSECURE_TASK_NOTASK')."</span>";
        }
        if ($task->state == 0) {
            return "<span class='text-danger'>".Text::_('CGSECURE_TASK_DISABLED')."</span>";
        }
        if ($task->locked) {
            return "<span class='text-danger'>".sprintf(Text::_('CGSECURE_TASK_LOCKED'), HTMLHelper::_('date', $task->locked, Text::_('DATE_FORMAT_FILTER_DATETIME')))."</span>";
        }
        return "<span class='text-success'>".sprintf(Text::_('CGSECURE_TASK_NEXT'), HTMLHelper::_('date', $task->next_execution, Text::_('DATE_FORMAT_FILTER_DATETIME')))."</span>";
    }

}
