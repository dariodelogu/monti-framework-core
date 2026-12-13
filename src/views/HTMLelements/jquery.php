<?php $this->start_script() ?>
	<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<?php $this->stop_script([
	"id" => "jquery_script",
	//the highest priority prints it before the scripts of the views, which depend on it
	"parsing_progressive" => PHP_INT_MAX
]) ?>
