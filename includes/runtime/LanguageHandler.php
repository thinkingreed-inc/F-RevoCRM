<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

/**
 * Class to handler language translations
 */
class Vtiger_Language_Handler {

	//Contains module language translations
	// 文言変更（LanguageConverter）を掛ける前の値を持つ。規則のモジュール名は「どの画面から頼まれたか」で決まり、
	// 読み込んだ時点では分からないため、変換は値を返す出口で1回だけ行う
	protected static $languageContainer;
	// getModuleStringsFromFile が返す、文言変更を掛けた後の値（[言語][ファイル][頼んだ側のモジュール名]）
	protected static $convertedContainer = array();
	protected static $fileExists = array();
	protected static $userLanguage;

	/**
	 * Functions that gets translated string
	 * @param <String> $key - string which need to be translated
	 * @param <String> $module - module scope in which the translation need to be check
	 * @return <String> - translated string
	 */
	public static function getTranslatedString($key, $module = '', $currentLanguage = '') {
		if (empty($currentLanguage)) {
			$currentLanguage = self::getLanguage();
		}
		//decoding for Start Date & Time and End Date & Time 
		if (!is_array($key))
			$key = decode_html($key);
		$translatedString = self::lookupString($currentLanguage, $key, $module, 'languageStrings');

		// label not found in users language pack, then check in the default language pack(config.inc.php)
		if ($translatedString === null) {
			$defaultLanguage = vglobal('default_language');
			if (!empty($defaultLanguage) && strcasecmp($defaultLanguage, $currentLanguage) !== 0) {
				$translatedString = self::lookupString($defaultLanguage, $key, $module, 'languageStrings');
			}
		}

		// If translation is not found then return label
		if ($translatedString === null) {
			$translatedString = $key;
		}
		// 文言変更はここで1回だけ掛ける（言語ファイルの値は変換前のまま持っている）
		$translatedString = Settings_LanguageConverter_Module_Model::convertTranslate($translatedString, $module, $currentLanguage);
		return $translatedString;
	}

	/**
	 * Function returns language specific translated string
	 * @param <String> $language - en_us etc
	 * @param <String> $key - label
	 * @param <String> $module - module name
	 * @return <String> translated string or null if translation not found
	 */
	public static function getLanguageTranslatedString($language, $key, $module = '') {
		$translatedString = self::lookupString($language, $key, $module, 'languageStrings');
		if ($translatedString === null) {
			return null;
		}
		return Settings_LanguageConverter_Module_Model::convertTranslate($translatedString, $module, $language);
	}

	/**
	 * 言語ファイルから文言を探す（文言変更は掛けない）
	 * モジュール → 親モジュール（Settings 配下は Settings.Vtiger）→ 共通（Vtiger）の順に探す
	 * @param <String> $language - en_us etc
	 * @param <String> $key - label
	 * @param <String> $module - module name
	 * @param <String> $type - languageStrings or jsLanguageStrings
	 * @return <String> 変換前の文言。見つからなければ null
	 */
	protected static function lookupString($language, $key, $module, $type) {
		if (is_array($module))
			return null;
		$module = str_replace(':', '.', $module);
		$moduleStrings = self::loadModuleStrings($language, $module);
		if (!empty($moduleStrings[$type][$key])) {
			return $moduleStrings[$type][$key];
		}
		// Lookup for the translation in base module, in case of sub modules, before ending up with common strings
		if (strpos($module, '.') > 0) {
			$baseModule = substr($module, 0, strpos($module, '.'));
			if ($baseModule == 'Settings') {
				$baseModule = 'Settings.Vtiger';
			}
			$moduleStrings = self::loadModuleStrings($language, $baseModule);
			if (!empty($moduleStrings[$type][$key])) {
				return $moduleStrings[$type][$key];
			}
		}

		$commonStrings = self::loadModuleStrings($language);
		if (!empty($commonStrings[$type][$key])) {
			return $commonStrings[$type][$key];
		}
		return null;
	}

	/**
	 * Functions that gets translated string for Client side
	 * @param <String> $key - string which need to be translated
	 * @param <String> $module - module scope in which the translation need to be check
	 * @return <String> - translated string
	 */
	public static function getJSTranslatedString($language, $key, $module = '') {
		if (empty($language)) {
			$language = self::getLanguage();
		}

		$translatedString = self::lookupString($language, $key, $module, 'jsLanguageStrings');
		if ($translatedString === null) {
			$translatedString = $key;
		}
		return Settings_LanguageConverter_Module_Model::convertTranslate($translatedString, $module, $language);
	}

	/**
	 * Function that returns translation strings from file
	 * 文言変更を1回掛けた値を返す。$contextModule を省略したときは、読み込むファイルのモジュールの規則を掛ける
	 * @param <String> $module - module Name
	 * @param <String> $contextModule - 文言変更のモジュール別の規則に使うモジュール名（どの画面から頼まれたか）
	 * @return <array> - array if module has language strings else returns empty array
	 */
	public static function getModuleStringsFromFile($language, $module='Vtiger', $contextModule = null){
		if ($contextModule === null) {
			$contextModule = $module;
		}
		$file = str_replace(':', '.', $module);
		if (isset(self::$convertedContainer[$language][$file][$contextModule])) {
			return self::$convertedContainer[$language][$file][$contextModule];
		}
		$strings = self::loadModuleStrings($language, $module);
		foreach ($strings as $type => $values) {
			$strings[$type] = self::convertStrings($values, $contextModule, $language);
		}
		self::$convertedContainer[$language][$file][$contextModule] = $strings;
		return $strings;
	}

	/**
	 * 文言の配列の全部の値に文言変更を1回掛ける
	 * @param <Array> $strings - key => 文言
	 * @param <String> $module - 文言変更のモジュール別の規則に使うモジュール名
	 * @param <String> $language - en_us etc
	 * @return <Array>
	 */
	public static function convertStrings($strings, $module, $language) {
		foreach ($strings as $key => $value) {
			$strings[$key] = Settings_LanguageConverter_Module_Model::convertTranslate($value, $module, $language);
		}
		return $strings;
	}

	/**
	 * 言語ファイルを読み込む（文言変更は掛けない）
	 * @global <array> $languageStrings - language specific string which is used in translations
	 * @param <String> $language - en_us etc
	 * @param <String> $module - module Name
	 * @return <array> - array if module has language strings else returns empty array
	 */
	protected static function loadModuleStrings($language, $module='Vtiger'){
		$module = str_replace(':', '.', $module);
		if (!empty(self::$languageContainer[$language][$module])) {
		    return self::$languageContainer[$language][$module];
		}
		if(empty(self::$languageContainer[$language][$module])){
			$qualifiedName = 'languages.'.$language.'.'.$module;
			$file = Vtiger_Loader::resolveNameToPath($qualifiedName);
			$languageStrings = $jsLanguageStrings = array();
			if (!self::$fileExists[$file]) {
				self::$fileExists[$file] = file_exists($file) ? 'yes' : 'no';
			}
			if (self::$fileExists[$file] == 'yes') {
				checkFileAccessForInclusion($file);
				require $file;
				self::$languageContainer[$language][$module]['languageStrings'] = $languageStrings;
				self::$languageContainer[$language][$module]['jsLanguageStrings'] = $jsLanguageStrings;
			}
		}
		// add custom translation for module from language/custom/$language/$module.php file
		$qualifiedCustomName = 'languages.custom.'.$language.'.'.$module;
        $file = Vtiger_Loader::resolveNameToPath($qualifiedCustomName);

        $languageStrings = $jsLanguageStrings = array();
		if (!self::$fileExists[$file]) {
			self::$fileExists[$file] = file_exists($file) ? 'yes' : 'no';
		}
		if (self::$fileExists[$file] == 'yes') {            
			checkFileAccessForInclusion($file);	
			require $file;
			self::$languageContainer[$language][$module]['languageStrings'] = array_merge(self::$languageContainer[$language][$module]['languageStrings'],$languageStrings);
			self::$languageContainer[$language][$module]['jsLanguageStrings'] = array_merge(self::$languageContainer[$language][$module]['jsLanguageStrings'],$jsLanguageStrings);
		} 
		$return = array();
		if(isset(self::$languageContainer[$language][$module])){
			$return = self::$languageContainer[$language][$module];
		}
		return $return;
	}

	/**
	 * Function that returns current language
	 * @return <String> -
	 */
	public static function getLanguage() {
		if (self::$userLanguage) {
			return self::$userLanguage;
		}
		$userModel = Users_Record_Model::getCurrentUserModel();
		$language = '';
		if (!empty($userModel) && $userModel->has('language')) {
			$language = $userModel->get('language');
		}
		$userLang = empty($language) ? vglobal('default_language') : $language;
		self::$userLanguage = $userLang;
		return $userLang;
	}

	/**
	 * Function that returns current language short name
	 * @return <String> -
	 */
	public static function getShortLanguageName() {
		$language = self::getLanguage();
		return substr($language, 0, 2);
	}

	/**
	 * Function returns module strings
	 * @param <String> $module - module Name
	 * @param <String> languageStrings or jsLanguageStrings
	 * @return <Array>
	 */
	public static function export($module, $type = 'languageStrings') {
		$userSelectedLanguage = self::getLanguage();
		$defaultLanguage = vglobal('default_language');
		$languages = array($userSelectedLanguage);
		//To merge base language and user selected language translations
		if ($userSelectedLanguage != $defaultLanguage) {
			array_push($languages, $defaultLanguage);
		}


		$resultantLanguageString = array();
		foreach ($languages as $currentLanguage) {
			$exportLangString = array();

			$moduleStrings = self::loadModuleStrings($currentLanguage, $module);
			if (!empty($moduleStrings[$type])) {
				$exportLangString = $moduleStrings[$type];
			}

			// Lookup for the translation in base module, in case of sub modules, before ending up with common strings
			if (strpos($module, '.') > 0) {
				$baseModule = substr($module, 0, strpos($module, '.'));
				if ($baseModule == 'Settings') {
					$baseModule = 'Settings.Vtiger';
				}
				$moduleStrings = self::loadModuleStrings($currentLanguage, $baseModule);
				if (!empty($moduleStrings[$type])) {
					$exportLangString += $commonStrings[$type];
				}
			}

			$commonStrings = self::loadModuleStrings($currentLanguage);
			if (!empty($commonStrings[$type])) {
				$exportLangString += $commonStrings[$type];
			}
			$resultantLanguageString += $exportLangString;
		}

		// 文言変更はここで1回だけ掛ける（頼んだ側のモジュールの規則も掛かるよう、読み込みでは変換していない）
		return self::convertStrings($resultantLanguageString, $module, $userSelectedLanguage);
	}

	/**
	 * Function to returns all language information
	 * @return <Array>
	 */
	public static function getAllLanguages() {
		return Vtiger_Language::getAll();
	}

	/**
	 * Function to get the label name of the Langauge package
	 * @param <String> $name
	 */
	public static function getLanguageLabel($name) {
		$db = PearDatabase::getInstance();
		$languageResult = $db->pquery('SELECT label FROM vtiger_language WHERE prefix = ?', array($name));
		if ($db->num_rows($languageResult)) {
			return $db->query_result($languageResult, 0, 'label');
		}
		return false;
	}

}

function vtranslate($key, $moduleName = '') {
	$unformattedArgs = func_get_args();
	if(php7_count($unformattedArgs) > 2){ 
		// slice an array by taking first 2 values into another array.
		$formattedArgs = array_slice($unformattedArgs,0,2);
		// Make third value as empty
		$formattedArgs['2'] = '';
		$sliced_part = array_slice($unformattedArgs,2);
		foreach ($sliced_part as $key => $value) {
			array_push($formattedArgs,$value);
		}
		$args = $formattedArgs;
	} else {
		$args = $unformattedArgs;
	}
	$formattedString = call_user_func_array(array('Vtiger_Language_Handler', 'getTranslatedString'), $args);

    if(php7_count($unformattedArgs) > 2){
		// Remove first three values from an array (key,modulename,languagecode)
		array_shift($args); array_shift($args);array_shift($args);
	} else {
		// Remove first two values from an array (key,modulename)
		array_shift($args); array_shift($args);
	}
	if(is_array($args) && !empty($args)) {
		$formattedString = call_user_func_array('vsprintf', array($formattedString, $args));
	}

	// 文言変更は getTranslatedString で掛け済み。ここで重ねて掛けない
	return $formattedString;
}

function vJSTranslate($key, $moduleName = '') {
	$args = func_get_args();
	return call_user_func_array(array('Vtiger_Language_Handler', 'getJSTranslatedString'), $args);
}
