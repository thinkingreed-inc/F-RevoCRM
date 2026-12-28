/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is: vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

Settings_Vtiger_List_Js("Settings_Users_List_Js",{
	showTransferOwnershipForm : function() {
		var thisInstance = this;
		app.helper.showProgress();

		var data = {
			'module' : app.getModuleName(),
			'view' : 'TransferOwnership'
		};

		app.request.post({'data':data}).then(function(err, response) {
			app.helper.hideProgress();
			if(err === null) {
				app.helper.showModal(response);
				thisInstance.registerTransferOwnership();
			}else {
				app.helper.showErrorNotification({"message":err.message});
			}
		});
	},

	registerTransferOwnership : function() {
		jQuery('#transferOwner').on('submit',function(e) {
			e.preventDefault();
			var form = jQuery(e.currentTarget);
			app.helper.showProgress();
			app.helper.hideModal();
			var params = form.serializeFormData();

			app.request.post({'data':params}).then(function(err, response) {
				app.helper.hideProgress();
				if(err === null) {
					app.helper.showSuccessNotification({'message': response.message});
					var listInstance = new Settings_Users_List_Js;
					listInstance.loadListViewRecords();
				} else {
					app.helper.showErrorNotification({'message':err.message});
				}
			});
		});
	},

	triggerChangePassword : function (url, module){
		app.request.get({'url' :url}).then(
			function(err, data) {
				if(err === null) {
					app.helper.showModal(data);
					var form = jQuery('#changePassword');

					form.on('submit',function(e){
						e.preventDefault();
					});

					var params = {
						submitHandler: function(form) {
							form = jQuery(form);
							var new_password  = form.find('[name="new_password"]');
							var confirm_password = form.find('[name="confirm_password"]');
							var old_password  = form.find('[name="old_password"]');
							var userid = form.find('[name="userid"]').val();

							if(!app.helper.checkStrengthPassword(new_password.val())) {
								var errorMessage = app.vtranslate('JS_INVALID_STRENGTH_PASSWORDS');
								app.helper.showErrorNotification({"message":errorMessage});
								return false;
							}

							if(new_password.val() === confirm_password.val()){
								var params = {
									'data' : {
										'module': app.getModuleName(),
										'action' : "SaveAjax",
										'mode' : 'savePassword',
										'old_password' : old_password.val(),
										'new_password' : new_password.val(),
										'userid' : userid
									}
								};

								app.request.post(params).then(
									function(err, data) {
										if(err == null){
											app.helper.hideModal();
											var successMessage = app.vtranslate(data.message);
											app.helper.showSuccessNotification({"message":successMessage});
										}else{
											app.helper.showErrorNotification({"message":err});	
											return false;
										}
									}
								);
							} else {
								var errorMessage = app.vtranslate('JS_PASSWORD_MISMATCH_ERROR');
								app.helper.showErrorNotification({"message":errorMessage});
								return false;
							}
						}
					};
					form.vtValidate(params);
				}else {
					app.helper.showErrorNotification({'message': err.message});
				}
			}
		);
	},

	triggerChangeUsername: function (url) {
		app.helper.showProgress(app.vtranslate('JS_PLEASE_WAIT'));

		app.request.post({'url' : url}).then(function (err, data) {
			app.helper.hideProgress();
			if(err === null) {
				var callback = function (data) {
					var form = data.find('#changeUsername');

					var params = {
						submitHandler : function(form) {
							var form = jQuery(form);
							Settings_Users_List_Js.changeUserName(form);
						}
					};

					form.vtValidate(params);
				};
				var params = {
					cb : callback
				};
				app.helper.showModal(data, params);
			}
		});
	},

	changeUserName: function (form) {
		var newUsername = form.find('[name="new_username"]');
		var userid = form.find('[name="userid"]');

		app.helper.showProgress(app.vtranslate('JS_PLEASE_WAIT'));

		var params = {
			module: app.getModuleName(),
			action: 'SaveAjax',
			mode: 'changeUsername',
			newUsername: newUsername.val(),
			userid: userid.val()
		};
		vtUtils.hideValidationMessage(newUsername);

		app.request.post({'data' : params}).then(function (err, data) {
			app.helper.hideProgress();

			if(err === null) {
				app.helper.showSuccessNotification({'message' : app.vtranslate(data)});
				app.helper.hideModal();
				location.reload();
			}else {
				var params = {
					position: {
						my: 'bottom left',
						at: 'top left',
						container : form
					},
				};
				vtUtils.showValidationMessage(newUsername, app.vtranslate(err.message), params);
				return false;
			}
		});
	}
},{

	// 一覧は <users-list> が描くので、読み直しを依頼するだけ
	loadListViewRecords : function() {
		window.dispatchEvent(new CustomEvent('users-list:reload'));
		return jQuery.Deferred().resolve().promise();
	},

	registerEvents : function() {
		// 親の一覧用のイベントは付けない
	}
});
