<?php
	router()->get("/sitemap.xml", [\App\System\Document\Document::class, "sitemap"])->name("sitemap.show")->withoutLanguage();
	router()->get("/sitemap", [\App\System\Document\Document::class, "generate"])->name("sitemap.generate")->withoutLanguage();

	router()->get("/robots.txt", [\App\System\Document\Document::class, "robots"])->name("robots")->withoutLanguage();
	router()->get("/llms.txt", [\App\System\Document\Document::class, "llms"])->name("llms")->withoutLanguage();
	router()->get("/site.webmanifest", [\App\System\Document\Document::class, "webmanifest"])->name("webmanifest")->withoutLanguage();

	router()->get("/monti/src/{path:.*}", [\App\System\Http\AssetsController::class, "show"])
		->name("monti.src")
		->withoutLanguage();

	router()->get("/change-language/{language}", [\App\System\Translation\LanguageController::class, "change"])
		->name("language.change")
		->withoutLanguage();
