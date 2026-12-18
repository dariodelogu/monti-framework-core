<?php
	namespace App\Classes\Sitemap;

	class Url {
		/**
		 * @var        array  URL by locale
		 */
		private $alternates = [];

		/**
		 * "lastmod" is a \DateTimeInterface, the current date if empty
		 */
		public 	$loc = "",
				$lastmod = "",
				$changefreq = "yearly",
				$priority = "1.0"
		;

		/**
		 * @return     string
		 */
		public function render() {
			$lastmod = $this->lastmod ?: new \DateTime();
			$result = '
				<url>
					<loc>' . $this->escape($this->loc ?? "") . '</loc>
					<lastmod>' . $lastmod->format("c") . '</lastmod>
					<changefreq>' . ($this->changefreq ?? "monthly") . '</changefreq>
					<priority>' . ($this->priority ?? "0.7") . '</priority>
			';
			foreach($this->alternates ?? [] as $locale => $url) {
				$result .= '
					<xhtml:link xmlns:xhtml="http://www.w3.org/1999/xhtml" rel="alternate" hreflang="' . $this->escape($locale ?? "") . '" href="' . $this->escape($url ?? "") . '"/>';
			}
			$result .= '
				</url>
			';
			return $result;
		}

		/**
		 * Makes a value safe inside the XML, without encoding twice what is already encoded.
		 * @param      string  $value  Plain or already encoded value
		 * @return     string
		 */
		private function escape(string $value): string {
			return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, "UTF-8", false);
		}

		/**
		 * "_" in the locale becomes "-".
		 * @param      string  $locale  Locale, "_" is converted to "-"
		 * @param      string  $url  Absolute URL
		 */
		public function addAlternate(string $locale, string $url) {
			$locale = str_replace("_", "-", $locale);
			$this->alternates[$locale] = $url;
		}
	}