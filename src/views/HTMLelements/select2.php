<?php
	/*
		Takes the arguments of HTMLelements/select, plus:
		- search_url: endpoint of the AJAX search, without it the options are the printed ones
		- params_function: global JS function returning more search parameters, it receives the select
		- select2_options: options passed to select2
	*/
	$attributes = $attributes ?? [];
	$attributes["data-select2-init"] = "true";
	if(!empty($search_url)) {
		$attributes["data-select2-url"] = $search_url;
	}
	if(!empty($params_function)) {
		$attributes["data-select2-params"] = $params_function;
	}
	if(!empty($select2_options)) {
		$attributes["data-select2-options"] = json_encode($select2_options);
	}
	echo view("HTMLelements/jquery");
?>

<?php $this->start_style() ?>
	<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
<?php $this->stop_style(["id" => "select2_style"]) ?>

<?php //the theme was written for select2 4.0: without these rules the search field of a multiple select takes a row of its own ?>
<?php $this->start_style() ?>
	<style>
		.select2-container.select2-container--bootstrap-5 .select2-selection--multiple {
			display: flex;
			flex-wrap: wrap;
			align-items: center;
			gap: .375rem;
			/* same height of the other fields, also with chosen values */
			padding-top: .3125rem;
			padding-bottom: .3125rem;
		}

		.select2-container.select2-container--bootstrap-5 .select2-selection--multiple .select2-selection__rendered {
			display: contents;
		}

		.select2-container.select2-container--bootstrap-5 .select2-selection--multiple .select2-selection__rendered .select2-selection__choice {
			margin: 0;
			padding-top: 0;
			padding-bottom: 0;
		}

		.select2-container.select2-container--bootstrap-5 .select2-selection--multiple .select2-search {
			width: auto;
			flex: 1 1 auto;
		}
	</style>
<?php $this->stop_style([
	"id" => "select2_multiple_style",
	"minify" => true
]) ?>

<?= view("HTMLelements/select", [
	"attributes" => $attributes,
	"options" => $options ?? [],
	"value" => $value ?? null,
	"id" => $id ?? null,
	"empty" => $empty ?? null,
	"empty_value" => $empty_value ?? null,
	"empty_text" => $empty_text ?? null
]) ?>

<?php $this->start_script() ?>
	<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<?php $this->stop_script([
	"id" => "select2_script",
	"parsing_progressive" => PHP_INT_MAX - 1
]) ?>

<?php $this->start_script() ?>
	<script>
		//call it again for the selects added to the page later, or to give them more options
		var initSelect2 = function(containerSelector, customOptions) {
			$(containerSelector + " select[data-select2-init]").each(function() {
				var select = this;
				//already set up by a script of the page: the call without options must not replace its ones
				if(!customOptions && $(select).hasClass("select2-hidden-accessible")) {
					return;
				}
				var options = {
					theme: "bootstrap-5",
					width: "100%",
					placeholder: "",
					//inside a modal the search field gets the focus only if the dropdown is in it
					dropdownParent: $(select.closest(".swal2-html-container, .modal-content") ?? document.body)
				};

				var searchUrl = select.getAttribute("data-select2-url");
				if(searchUrl) {
					options.ajax = {
						url: searchUrl,
						dataType: "json",
						data: function(params) {
							var search = {
								q: params.term
							};
							//set by the params_function argument of the view
							var paramsFunctionName = select.getAttribute("data-select2-params");
							var paramsFunction = window[paramsFunctionName];
							if(paramsFunction) {
								var extraParams = paramsFunction(select);
								Object.assign(search, extraParams);
							}
							return search;
						}
					};
				}

				var viewOptions = JSON.parse(select.getAttribute("data-select2-options") ?? "{}");
				Object.assign(options, viewOptions, customOptions);
				$(select).select2(options);
			});
		};

		$(document).ready(function() {
			initSelect2("body");
			$(document).on("select2:open", function() {
				document.querySelector(".select2-container--open .select2-search__field")?.focus();
			});
		});
	</script>
<?php $this->stop_script([
	"id" => "select2_init_script",
	//before the scripts of the views, which can use the initialised selects
	"parsing_progressive" => PHP_INT_MAX
]) ?>
