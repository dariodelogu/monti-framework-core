/**
 * Adds search, ordering and pagination to a table.
 * With options.fromRemote the rows are read from options.remoteURL (see App\Classes\MontiTable).
 * The elements with data-montitable-table="options.name" are filters: data-montitable-events tells on which events.
 * A remote table sends their values. A local one searches them in the column set by data-montitable-column.
 * Checkboxes with a shared name ending with "[]" send the list of the checked values.
 */
var MontiTable = function(table, options) {
	var _this = this;

	options = options || {};
	options.fromRemote = typeof options.fromRemote === "boolean" ? options.fromRemote : false;
	options.remoteURL = options.remoteURL || "";
	options.lengthOptions = options.lengthOptions || [10, 25, 50];
	options.searchDelay = typeof options.searchDelay === "number" ? options.searchDelay : 250;
	options.lengthMenu = typeof options.lengthMenu === "boolean" ? options.lengthMenu : true;
	options.searching = typeof options.searching === "boolean" ? options.searching : true;
	options.paginationInfo = typeof options.paginationInfo === "boolean" ? options.paginationInfo : true;
	options.ordering = Array.isArray(options.ordering) ? options.ordering : [];
	options.orderable = typeof options.orderable === "boolean" ? options.orderable : true;
	this.options = options;

	var translations = options.translations || {};
	this.translations = {
		loading: translations.loading || "Loading...",
		topControls: Object.assign({
			rowsPerPage: "Rows per page:",
			search: "Search"
		}, translations.topControls),
		bottomControls: Object.assign({
			info: "Rows from :from to :to of :of",
			previousPage: "Previous page",
			nextPage: "Next page"
		}, translations.bottomControls)
	};

	this.renderCount = 1;
	this.rendering = false;
	this.lastRequestNumber = 0;
	this.searchTimeout = undefined;
	this.filterTimeout = undefined;
	this.onRender = function() {};
	this.onInit = function() {};
	this.filterRow = () => true;

	this.table = {
		get: () => table,
		head: () => _this.table.get().tHead,
		body: () => _this.table.get().tBodies[0],
		empty: function() {
			this.body().innerHTML = "";
		},
		rows: {
			originalCollection: [],
			collection: [],
			create: function(data) {
				var row = document.createElement("tr");
				data.forEach(function(content) {
					row.insertCell().innerHTML = content;
				});
				return row;
			},
			//all the rows of a local table, the ones of the current page of a remote one
			//an arrow function has no "this" of its own: the collection is reached from the instance
			get: () => _this.table.rows.collection,
			//the rows that match the search, ordered
			getFiltered: () => _this.ordering._sort(_this.searching.filterRows(_this.searching.getTerm())),
			//the rows of the current page
			getShown: () => Array.from(_this.table.body().rows),
			//the row is shown from the next render()
			add: (addedRow) => _this.table.rows.collection.push(addedRow),
			remove: function(removedRow) {
				this.collection = this.collection.filter(function(row) {
					return row !== removedRow;
				});
				removedRow.remove();
			},
			//prints the rows of the current page
			draw: function(rows) {
				var body = _this.table.body();
				var length = _this.getRowsPerPage();
				//a remote table already holds only the rows of the current page
				var offset = options.fromRemote ? 0 : (_this.pagination.currentPage - 1) * length;
				var pageRows = (rows || this.collection).slice(offset, offset + length);

				_this.table.empty();
				pageRows.forEach(function(row) {
					body.append(row);
				});
			}
		}
	};

	//wraps the table with the controls, in the same position
	var lengthMenu = "";
	if(options.lengthMenu) {
		lengthMenu = '<div>' + this.translations.topControls.rowsPerPage +
			' <select name="length">' +
				options.lengthOptions.map(function(length) {
					return '<option value="' + length + '">' + length + '</option>';
				}).join("") +
			'</select>' +
		'</div>';
	}
	var search = "";
	if(options.searching) {
		search = '<div><input type="search" name="q"/></div>';
	}

	this.template = '<div class="st-top-controls">' + lengthMenu + search + '</div>' +
		'<div class="st-wrapper"></div>' +
		'<div class="st-bottom-controls">' +
			(options.paginationInfo ? '<div class="st-info"></div>' : '') +
			'<div class="st-pagination">' +
				'<div class="st-pagination-wrapper">' +
					'<div class="st-pagination-prev"><a href="#" class="st-pagination-btn"></a></div>' +
					'<div class="st-pagination-pages"></div>' +
					'<div class="st-pagination-next"><a href="#" class="st-pagination-btn"></a></div>' +
				'</div>' +
			'</div>' +
		'</div>';

	this.container = document.createElement("div");
	this.container.classList.add("st-template");
	this.container.innerHTML = this.template;
	//set as attributes, not in the HTML: a translation can contain quotes
	this.container.querySelector(".st-pagination-prev a").setAttribute("aria-label", this.translations.bottomControls.previousPage);
	this.container.querySelector(".st-pagination-next a").setAttribute("aria-label", this.translations.bottomControls.nextPage);
	if(options.searching) {
		this.container.querySelector("input[type=search]").setAttribute("placeholder", this.translations.topControls.search);
	}
	table.parentNode.insertBefore(this.container, table);
	this.wrapper = this.container.querySelector(".st-wrapper");
	this.wrapper.appendChild(table);

	this.searching = {
		getTerm: function() {
			if(!options.searching) {
				return "";
			}
			return _this.container.querySelector(".st-top-controls input[type=search]").value.trim();
		},
		filterRows: function(term) {
			var searchedTerm = term.trim().toLowerCase();
			var rows = _this.table.rows.collection.filter(_this.filters.matcher());
			if(searchedTerm.length === 0) {
				return rows;
			}
			return rows.filter(function(row) {
				return Array.from(row.cells).some(function(cell) {
					return cell.innerText.trim().toLowerCase().includes(searchedTerm);
				});
			});
		},
		//waits for the end of the typing: without arguments the term of the search field is used
		_search: function(term, callback) {
			var searching = this;
			clearTimeout(_this.searchTimeout);
			_this.searchTimeout = setTimeout(function() {
				_this.searchTimeout = undefined;
				_this.pagination.currentPage = 1;
				if(options.fromRemote || (typeof term !== "string" && typeof callback !== "function")) {
					_this.render();
					return;
				}
				var rows = searching.filterRows(typeof term === "string" ? term : searching.getTerm());
				if(typeof callback === "function") {
					callback(rows);
				}
				else {
					_this.showRows(_this.ordering._sort(rows));
				}
			}, options.searchDelay);
		}
	};

	this.filters = {
		getElements: function() {
			if(!options.name) {
				return [];
			}
			return Array.from(document.querySelectorAll('[data-montitable-table="' + options.name + '"]'));
		},
		collect: function() {
			var values = {};
			this.getElements().forEach(function(element) {
				var key = element.getAttribute("name");
				if(!key) {
					return;
				}
				if(element.type === "checkbox" && key.endsWith("[]")) {
					//a group of checkboxes. Every checked one adds its value
					values[key] = values[key] || [];
					if(element.checked) {
						values[key].push(element.value);
					}
				}
				else if(element.type === "checkbox") {
					values[key] = element.checked ? "1" : "0";
				}
				else if(element.type === "select-multiple") {
					values[key] = Array.from(element.selectedOptions).map(function(option) {
						return option.value;
					});
				}
				else if(element.type !== "radio" || element.checked) {
					values[key] = element.value;
				}
			});
			return values;
		},
		matchesCell: function(cell, value) {
			//a multiple select and a group of checkboxes have an array of values
			var values = Array.isArray(value) ? value : [value];
			var expectedValues = values.filter(function(expectedValue) {
				return expectedValue !== undefined && expectedValue !== "";
			});
			if(expectedValues.length === 0) {
				return true;
			}

			//data-montitable-value replaces the text, for cells with badges or icons
			var cellValue = cell.textContent;
			var valueElement = cell.querySelector("[data-montitable-value]");
			if(valueElement) {
				cellValue = valueElement.getAttribute("data-montitable-value");
			}
			cellValue = cellValue.toLowerCase();

			return expectedValues.some(function(expectedValue) {
				return cellValue.includes(expectedValue.trim().toLowerCase());
			});
		},
		//the function that filters the rows of a local table
		matcher: function() {
			var filters = this;
			var values = this.collect();
			var columnFilters = this.getElements().filter(function(element) {
				if(element.type === "checkbox" && !element.checked) {
					return false;
				}
				return element.hasAttribute("data-montitable-column");
			});

			return function(row) {
				var matchesColumns = columnFilters.every(function(element) {
					var columnIndex = element.getAttribute("data-montitable-column");
					var name = element.getAttribute("name");
					return filters.matchesCell(row.cells[columnIndex], values[name]);
				});
				return matchesColumns && _this.filterRow(row, values);
			};
		},
		init: function() {
			var filters = this;
			this.getElements().forEach(function(element) {
				var events = (element.getAttribute("data-montitable-events") || "change").split(/\s+/).filter(Boolean);
				events.forEach(function(eventName) {
					element.addEventListener(eventName, function() {
						filters.renderDelayed();
					});
				});
			});
		},
		renderDelayed: function() {
			clearTimeout(_this.filterTimeout);
			_this.filterTimeout = setTimeout(function() {
				_this.filterTimeout = undefined;
				_this.pagination.currentPage = 1;
				_this.render();
			}, options.searchDelay);
		}
	};

	this.ordering = {
		init: function() {
			var ordering = this;
			var head = _this.table.head();
			if(!head) {
				return;
			}
			Array.from(head.rows).forEach(function(row) {
				Array.from(row.cells).forEach(function(cell) {
					cell.innerHTML = '<div class="st-thead-cell">' +
						'<div>' + cell.innerHTML + '</div>' +
						'<div class="st-ordering-arrows">' +
							'<div>' +
								'<div class="st-caret-up"></div>' +
								'<div class="st-caret-down"></div>' +
							'</div>' +
						'</div>' +
					'</div>';
					cell.querySelector(".st-thead-cell").addEventListener("click", function(e) {
						e.preventDefault();
						ordering.toggle(cell);
					});
				});
			});
		},
		toggle: function(clickedCell) {
			var currentDirection = clickedCell.getAttribute("data-order-direction");
			var nextDirection = this.getNextDirection(currentDirection);
			//only one column at a time can be ordered
			this.removeDirections(clickedCell.parentNode);
			if(nextDirection !== null) {
				this.setDirection(clickedCell, nextDirection);
			}
			_this.render();
		},
		//every click moves to the next state: not ordered, ascending, descending, not ordered
		getNextDirection: function(currentDirection) {
			if(currentDirection === "asc") {
				return "desc";
			}
			if(currentDirection === "desc") {
				return null;
			}
			return "asc";
		},
		removeDirections: function(headRow) {
			Array.from(headRow.cells).forEach(function(cell) {
				cell.removeAttribute("data-order-direction");
				cell.querySelector(".st-caret-up").classList.remove("active");
				cell.querySelector(".st-caret-down").classList.remove("active");
			});
		},
		setDirection: function(cell, direction) {
			var caretSelector = direction === "asc" ? ".st-caret-up" : ".st-caret-down";
			cell.setAttribute("data-order-direction", direction);
			cell.querySelector(caretSelector).classList.add("active");
		},
		get: function() {
			return Array.from(_this.table.get().querySelectorAll("[data-order-direction]")).map(function(cell) {
				return [
					cell.cellIndex,
					cell.getAttribute("data-order-direction")
				];
			});
		},
		//dates and amounts have to be compared as numbers
		getSortValue: function(cell) {
			if(!cell) {
				return "";
			}
			//cells without text, as icons, are compared by their markup
			var text = cell.textContent.trim() || cell.innerHTML.trim();
			var date = text.match(/^(\d{2})\/(\d{2})\/(\d{4})(?: (\d{2}):(\d{2}))?$/);
			if(date) {
				return Number(date[3] + date[2] + date[1] + (date[4] || "00") + (date[5] || "00"));
			}
			var amount = text.replace(/[\s€]/g, "");
			if(/^[+-]?\d{1,3}(\.\d{3})*(,\d+)?$/.test(amount)) {
				return Number(amount.replace(/\./g, "").replace(",", "."));
			}
			if(/^[+-]?\d+(\.\d+)?$/.test(amount)) {
				return Number(amount);
			}
			return text;
		},
		compareCells: function(firstCell, secondCell) {
			var firstValue = this.getSortValue(firstCell);
			var secondValue = this.getSortValue(secondCell);
			if(typeof firstValue === "number" && typeof secondValue === "number") {
				return firstValue - secondValue;
			}
			return String(firstValue).localeCompare(String(secondValue), undefined, {
				numeric: true,
				sensitivity: "base"
			});
		},
		_sort: function(rows) {
			var ordering = this;
			var order = this.get()[0];
			if(!order) {
				return rows;
			}
			var cellIndex = order[0];
			var direction = order[1] === "desc" ? -1 : 1;
			return rows.slice().sort(function(firstRow, secondRow) {
				return direction * ordering.compareCells(firstRow.cells[cellIndex], secondRow.cells[cellIndex]);
			});
		}
	};

	this.loader = {
		show: function() {
			if(_this.wrapper.querySelector(".st-loader")) {
				return;
			}
			var loader = document.createElement("div");
			loader.innerHTML = _this.translations.loading;
			loader.classList.add("st-loader");
			_this.wrapper.appendChild(loader);
		},
		hide: function() {
			var loader = _this.wrapper.querySelector(".st-loader");
			if(loader) {
				loader.remove();
			}
		}
	};

	this.pagination = {
		currentPage: 1,
		totalPages: 0,
		init: function(rowsTotal) {
			rowsTotal = rowsTotal || 0;
			var pagination = this;
			var length = _this.getRowsPerPage();
			this.totalPages = Math.ceil(rowsTotal / length);
			this.currentPage = Math.max(1, Math.min(this.currentPage, this.totalPages));

			_this.container.querySelector(".st-pagination-pages").innerHTML = this.getPageNumbers().map(function(pageNumber) {
				var attributes = "";
				if(pageNumber !== "...") {
					attributes = ' href="#" data-pagination-page="' + pageNumber + '"';
				}
				return '<div class="st-pagination-page-to">' +
					'<a' + attributes + ' class="st-pagination-btn ' + (pageNumber === pagination.currentPage ? "active" : "") + '">' + pageNumber + '</a>' +
				'</div>';
			}).join("");
			this.events.pages();

			if(options.paginationInfo) {
				var offset = (this.currentPage - 1) * length;
				_this.container.querySelector(".st-info").innerHTML = _this.translations.bottomControls.info
					.replace(":from", rowsTotal > 0 ? offset + 1 : 0)
					.replace(":to", Math.min(offset + length, rowsTotal))
					.replace(":of", rowsTotal);
			}
		},
		//the first, the last and the pages around the current one
		getPageNumbers: function() {
			var lastPage = Math.max(1, this.totalPages);
			var pageNumbers = [];
			for(var page = 1; page <= lastPage; page++) {
				if(page === 1 || page === lastPage || Math.abs(page - this.currentPage) <= 1) {
					pageNumbers.push(page);
				}
				else if(pageNumbers[pageNumbers.length - 1] !== "...") {
					pageNumbers.push("...");
				}
			}
			return pageNumbers;
		},
		events: {
			arrows: function() {
				_this.container.querySelector(".st-pagination-prev").addEventListener("click", function(e) {
					e.preventDefault();
					_this.pagination.setPage(_this.pagination.currentPage - 1);
				});
				_this.container.querySelector(".st-pagination-next").addEventListener("click", function(e) {
					e.preventDefault();
					_this.pagination.setPage(_this.pagination.currentPage + 1);
				});
			},
			pages: function() {
				Array.from(_this.container.querySelectorAll("[data-pagination-page]")).forEach(function(button) {
					button.addEventListener("click", function(e) {
						e.preventDefault();
						_this.pagination.setPage(button.getAttribute("data-pagination-page"));
					});
				});
			}
		},
		setPage: function(page) {
			this.currentPage = Math.max(1, Math.min(parseInt(page), this.totalPages));
			_this.render();
		}
	};

	this.getRowsPerPage = function() {
		if(!options.lengthMenu) {
			return parseInt(options.lengthOptions[0]);
		}
		return parseInt(this.container.querySelector(".st-top-controls select").value);
	};

	this.buildParams = function() {
		var data = {
			offset: (this.pagination.currentPage - 1) * this.getRowsPerPage(),
			length: this.getRowsPerPage(),
			q: this.searching.getTerm()
		};
		this.ordering.get().forEach(function(column) {
			data["ordering[" + column[0] + "]"] = column[1];
		});
		return Object.assign(data, this.filters.collect());
	};

	this.fetch = function(settings) {
		var success = typeof settings.success === "function" ? settings.success : function() {};
		var error = typeof settings.error === "function" ? settings.error : function() {};

		var url = new URL(options.remoteURL, window.location.href);
		var data = this.buildParams();
		Object.keys(data).forEach(function(key) {
			//a multiple select sends every chosen value: its name has to end with "[]"
			if(Array.isArray(data[key])) {
				data[key].forEach(function(value) {
					url.searchParams.append(key, value);
				});
				return;
			}
			url.searchParams.set(key, data[key]);
		});
		this.loader.show();
		fetch(url, {
			headers: {
				"X-Requested-With": "XMLHttpRequest"
			},
			cache: "no-cache"
		})
		.then(function(response) {
			if(!response.ok) {
				throw new Error("MontiTable: request to " + response.url + " failed with status " + response.status);
			}
			return response.json();
		})
		.then(success)
		.catch(error);
	};

	this.render = function() {
		this.rendering = true;
		if(options.fromRemote) {
			this.renderRemote();
		}
		else {
			this.renderLocal();
		}
	};

	this.renderLocal = () => _this.showRows(_this.table.rows.getFiltered());

	this.renderRemote = function() {
		this.lastRequestNumber++;
		var requestNumber = this.lastRequestNumber;

		this.fetch({
			success: function(result) {
				//a newer request has been sent in the meantime: this answer is out of date
				if(requestNumber !== _this.lastRequestNumber) {
					return;
				}
				_this.loader.hide();
				var requestedPage = _this.pagination.currentPage;
				_this.table.empty();
				_this.table.rows.collection = result.data.map(function(cells) {
					return _this.table.rows.create(cells);
				});
				_this.pagination.init(result.recordsTotal);
				//the requested page may not exist anymore, for example after a deletion
				if(_this.pagination.currentPage !== requestedPage) {
					_this.renderRemote();
					return;
				}
				_this.table.rows.draw();
				_this._onRender();
			},
			error: function(error) {
				console.error(error);
				if(requestNumber === _this.lastRequestNumber) {
					_this.loader.hide();
					_this.rendering = false;
				}
			}
		});
	};

	//pagination and body of a local table
	this.showRows = function(rows) {
		this.pagination.init(rows.length);
		this.table.rows.draw(rows);
		this._onRender();
	};

	this._onRender = function() {
		this.rendering = false;
		this.renderCount++;
		this.onRender();
	};

	this._onInit = function() {
		this.onInit();
	};

	this.init = function() {
		if(!options.fromRemote) {
			this.table.rows.originalCollection = Array.from(this.table.body().cloneNode(true).rows);
			this.table.rows.collection = Array.from(this.table.body().rows);
		}
		this.render();
		//delayed, so that onInit can be assigned after the constructor
		setTimeout(function() {
			_this._onInit();
		}, 0);
	};

	if(options.lengthMenu) {
		this.container.querySelector(".st-top-controls select").addEventListener("change", function() {
			_this.pagination.currentPage = 1;
			_this.render();
		});
	}
	if(options.searching) {
		this.container.querySelector(".st-top-controls input[type=search]").addEventListener("input", function() {
			_this.searching._search();
		});
	}
	this.filters.init();
	if(options.orderable) {
		this.ordering.init();
	}
	this.pagination.events.arrows();
	this.init();
};