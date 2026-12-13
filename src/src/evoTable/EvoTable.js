var EvoTable = function(table, options) {
	var _this = this;
	this.table = {
		get: function() {
			return table;
		},
		head: function() {
			return this.get().tHead;
		},
		body: function() {
			return this.get().tBodies[0];
		},
		empty: function() {
			this.body().innerHTML = "";
		},
		rows: {
			originalCollection: [],
			collection: [],
			create: function(data) {
				var row = document.createElement("tr");
				data.forEach(function(cell, cellIndex) {
					var newCell = row.insertCell(cellIndex);
					newCell.innerHTML = cell;
				});
				return row;
			},
			/*add: function(data) {
				var row = this.create(data);
				_this.table.rows.collection.push(row);
				return row;
			},*/
			getShown: function() {
				return Array.from(_this.table.get().tBodies[0].rows);
			},
			remove: function(row) {
				_this.table.rows.collection.forEach(function(el, i) {
					if(row === el) {
						var before = _this.table.rows.collection.slice(0, i);
						var after = _this.table.rows.collection.slice(i + 1);
						_this.table.rows.collection = before.concat(after);
						el.remove();
					}
				});
			},
			draw: function(rows) {
				var params = _this.buildParams();

				var collection = rows || this.collection;

				var to = params.offset + params.length;
				if(to > collection.length) {
					to = collection.length;
				}
				if(_this.options.fromRemote) {
					params.offset = 0;
				}
				_this.table.empty();
				collection.slice(params.offset, to).forEach(function(row) {
					_this.table.body().append(row/*.cloneNode(true)*/);
				});
			}
		}
	};
	this.renderCount = 1;

	this.translations = {
		loading: "Loading...",
		topControls: {
			rowsPerPage: "Rows per page:",
			search: "Search"
		},
		bottomControls: {
			info: "Rows from :from to :to of :of",
			previousPage: "Previous page",
			nextPage: "Next page"
		}
	}

	this.rendering = false;
	this.searchTimeout = undefined;

	options.fromRemote = typeof options.fromRemote === "boolean" ? options.fromRemote : false;
	options.remoteURL = options.remoteURL || "";
	options.lengthOptions = options.lengthOptions || [10, 25, 50];
	options.searchDelay = options.searchDelay || 250;
	options.lengthMenu = typeof options.lengthMenu === "boolean" ? options.lengthMenu : true;
	options.searching = typeof options.searching === "boolean" ? options.searching : true;
	options.paginationInfo = typeof options.paginationInfo === "boolean" ? options.paginationInfo : true;
	options.ordering = Array.isArray(options.ordering) ? options.ordering : [];
	options.orderable = typeof options.orderable === "boolean" ? options.orderable : true;

	this.options = options;

	this.template = `
		<div class="st-top-controls">
			` + (options.lengthMenu ? `
				<div>
					` + this.translations.topControls.rowsPerPage + `
					<select name="length">
						` + _this.options.lengthOptions.map(item => '<option value="' + item + '">' + item + '</option>').join("") + `
					</select>
				</div>
			` : '') + `
			` + (options.searching ? `
				<div>
					<input type="search" name="q" placeholder="` + this.translations.topControls.search + `"/>
				</div>
			` : '') + `
		</div>
		<div class="st-wrapper"></div>
		<div class="st-bottom-controls">
			` + (options.paginationInfo ? '<div class="st-info"></div>' : '') + `
			<div class="st-pagination">
				<div class="st-pagination-wrapper">
					<div class="st-pagination-prev"><a href="#" class="st-pagination-btn" aria-label="` + this.translations.bottomControls.previousPage + `"></a></div>
					<div class="st-pagination-pages"></div>
					<div class="st-pagination-next"><a href="#" class="st-pagination-btn" aria-label="` + this.translations.bottomControls.nextPage + `"></a></div>
				</div>
			</div>
		</div>
	`;

	//wrap table
	var tableTemplate = document.createElement("div");
	tableTemplate.classList.add("st-template");
	tableTemplate.innerHTML = this.template;
	table.parentNode.append(tableTemplate);
	var tableWrapper = tableTemplate.querySelector(".st-wrapper");
	tableWrapper.appendChild(table);

	if(options.lengthMenu) {
		var lengthMenu = tableTemplate.querySelector(".st-top-controls select");
		lengthMenu.addEventListener("change", function() {
			_this.render();
		});
	}
	if(options.searching) {
		var search = tableTemplate.querySelector(".st-top-controls input[type=search]");
		search.addEventListener("input", function() {
			_this.searching._search(_this.searching.getTerm());
		});
	}

	this.searching = {
		getTerm: function() {
			if(!options.searching) {
				return "";
			}
			return tableTemplate.querySelector(".st-top-controls input[type=search]").value.trim();
		},
		_search: function(term, cb) {
			cb = typeof cb === "function" ? cb : (rows) => _this.table.rows.draw(rows);
			if(_this.searchTimeout !== undefined) {
				clearTimeout(_this.searchTimeout);
			}
			_this.searchTimeout = setTimeout(function() {
				if(_this.options.fromRemote) {
					_this.render();
				}
				else {
					term = (typeof term === "string" ? term.trim() : _this.searching.getTerm()).toLowerCase();
					if(term.length > 0) {
						var filter = _this.table.rows.collection.filter(function(row) {
							var keep = false;
							Array.from(row.cells).forEach(function(cell) {
								let cellContent = cell.innerText.trim().toLowerCase();
								if(cellContent.indexOf(term) > -1) {
									keep = true;
								}
							});
							return keep;
						});
						cb(filter);
						return;
					}
					cb();
				}
				_this.searchTimeout = undefined;
			}, _this.options.searchDelay);
		}
	}

	this.filterTimeout = undefined;

	this.filters = {
		getElements: function() {
			if(!options.name) {
				return [];
			}
			return Array.from(document.querySelectorAll('[data-evotable-table="' + options.name + '"]'));
		},
		collect: function() {
			var values = {};
			this.getElements().forEach(function(el) {
				var key = el.getAttribute("name");
				if(!key) {
					return;
				}
				if(el.type === "checkbox") {
					values[key] = el.checked ? "1" : "0";
				}
				else if(el.type === "radio") {
					if(el.checked) {
						values[key] = el.value;
					}
				}
				else {
					values[key] = el.value;
				}
			});
			return values;
		},
		init: function() {
			this.getElements().forEach(function(el) {
				var events = (el.getAttribute("data-evotable-events") || "change").split(/\s+/).filter(Boolean);
				events.forEach(function(evt) {
					el.addEventListener(evt, function() {
						if(_this.filterTimeout !== undefined) {
							clearTimeout(_this.filterTimeout);
						}
						_this.filterTimeout = setTimeout(function() {
							_this.pagination.currentPage = 1;
							_this.render();
							_this.filterTimeout = undefined;
						}, _this.options.searchDelay);
					});
				});
			});
		}
	}
	this.filters.init();

	this.ordering = {
		init: function() {
			Array.from(_this.table.head().rows).forEach(function(row) {
				Array.from(row.cells).forEach(function(cell) {
					cell.innerHTML = `
						<div class="st-thead-cell">
							<div>` + cell.innerHTML + `</div>
							<div class="st-ordering-arrows">
								<div>
									<div class="st-caret-up"></div>
									<div class="st-caret-down"></div>
								</div>
							</div>
						</div>
					`;
					cell.querySelector(".st-thead-cell").addEventListener("click", function(e) {
						e.preventDefault();
						Array.from(row.cells).forEach(function(el) {
							if(el !== cell) {
								el.removeAttribute("data-order-direction");
								el.querySelector(".st-caret-up").classList.remove("active");
								el.querySelector(".st-caret-down").classList.remove("active");
							}
						});
						var up = this.querySelector(".st-caret-up");
						var down = this.querySelector(".st-caret-down");
						if(!up.classList.contains("active") && !down.classList.contains("active")) {
							up.classList.add("active");
							cell.setAttribute("data-order-direction", "asc");
						}
						else {
							if(cell.getAttribute("data-order-direction") == "asc") {
								cell.setAttribute("data-order-direction", "desc");
							}
							else {
								cell.setAttribute("data-order-direction", "asc");
							}
							up.classList.toggle("active");
							down.classList.toggle("active");
						}
						_this.render();
					});
				});
			});
		},
		get: function() {
			var ordering = [];
			Array.from(table.querySelectorAll("[data-order-direction]")).forEach(function(cell) {
				var index = Array.prototype.indexOf.call(cell.parentNode.children, cell);
				ordering.push([index, cell.getAttribute("data-order-direction")]);
			});
			return ordering;
		},
		_sort: function(rows) {
			var order = this.get()[0];
			if(!order) {
				return rows;
			}
			return rows.toSorted(function(a, b) {
				var compare = a.cells[order[0]].innerHTML.toLowerCase() < b.cells[order[0]].innerHTML.toLowerCase()
				if(order[1] === "desc") {
					compare = a.cells[order[0]].innerHTML.toLowerCase() > b.cells[order[0]].innerHTML.toLowerCase()
				}
				if(compare) {
					return -1;
				}
				else {
					return 1;
				}
				return 0;
			});
		},
		reorder: function(cb) {
			cb = typeof cb === "function" ? cb : function() {};
			if(_this.searching.getTerm().length) {
				_this.searching._search(_this.searching.getTerm(), function(rows) {
					cb(_this.ordering._sort(rows));
				});
			}
			else {
				cb(this._sort(_this.table.rows.collection));
			}
		}
	}
	if(options.orderable) {
		this.ordering.init();
	}
	
	this.loader = {
		show: function() {
			var div = document.createElement("div");
			div.innerHTML = _this.translations.loading;
			div.classList.add("st-loader");
			tableWrapper.appendChild(div);
		},
		hide: function() {
			var loader = tableWrapper.querySelector(".st-loader");
			if(loader) {
				loader.remove();
			}
		}
	}

	this.getRowsPerPage = function() {
		if(!options.lengthMenu) {
			return 10;
		}
		return parseInt(tableTemplate.querySelector(".st-top-controls select").value);
	}

	this.buildParams = function() {
		var page = _this.pagination.currentPage;
		var data = {
			offset: (this.getRowsPerPage() * page) - this.getRowsPerPage(),
			length: this.getRowsPerPage(),
			//q: tableTemplate.querySelector(".st-top-controls input[type=search]").value,
			q: _this.searching.getTerm(),
		};
		_this.ordering.get().forEach(function(col) {
			data["ordering[" + col[0] + "]"] = col[1];
		});
		var filters = _this.filters.collect();
		for(var key in filters) {
			data[key] = filters[key];
		}
		return data;
	}

	this.pagination = {
		currentPage: 1,
		totalPages: 0,
		init: function(rowsTotal, rowsFiltered) {
			rowsTotal = rowsTotal || 0;
			rowsFiltered = rowsFiltered || 0;
			var length = _this.getRowsPerPage();
			var pages = Math.ceil(rowsTotal / length);
			_this.pagination.totalPages = pages;
			if(pages < 1) {
				pages = 1;
			}

			var pagesBtns = [];

			for(i = 1; i <= pages; i++) {
				pagesBtns.push(i);
				if(i == 5) {
					break;
				}
			}

			if(pages > 5) {
				pagesBtns[3] = "...";
				pagesBtns[4] = pages;
			}
			
			var pagesHTML = pagesBtns.map(function(item) {
				return `<div class="st-pagination-page-to">
							<a href="#" data-pagination-page="` + item + `" class="st-pagination-btn ` + (item == _this.pagination.currentPage ? 'active' : '') + `">` + item + `</a>
						</div>`;
			}).join("");
			var div = tableTemplate.querySelector(".st-pagination-wrapper .st-pagination-pages");
			div.innerHTML = pagesHTML;
			this.events.pages();
			
			var params = _this.buildParams();

			var to = params.offset + params.length;
			if(to > rowsTotal) {
				to = rowsTotal;
			}
			/*_this.table.empty();
			_this.table.rows.collection.slice(params.offset, to).forEach(function(row) {
				_this.table.body().append(row);
			});*/
			if(options.paginationInfo) {
				tableTemplate.querySelector(".st-info").innerHTML = _this.translations.bottomControls.info
				.replace(":from", rowsTotal > 0 ? params.offset + 1 : 0)
				.replace(":to", to)
				.replace(":of", rowsTotal);
			}
		},
		events: {
			arrows: function() {
				tableTemplate.querySelector(".st-pagination-prev").addEventListener("click", function(e) {
					e.preventDefault();
					_this.pagination.setPage(_this.pagination.currentPage - 1);
				});
				tableTemplate.querySelector(".st-pagination-next").addEventListener("click", function(e) {
					e.preventDefault();
					_this.pagination.setPage(_this.pagination.currentPage + 1);
				});
			},
			pages: function() {
				Array.from(tableTemplate.querySelectorAll(".st-pagination-page-to a")).forEach(function(btn) {
					btn.addEventListener("click", function(e) {
						e.preventDefault();
						_this.pagination.setPage(this.getAttribute("data-pagination-page"));
					});
				});
			}
		},
		setPage: function(page) {
			if(page > this.totalPages) {
				page = this.totalPages;
			}
			if(page < 1) {
				page = 1;
			}
			this.currentPage = parseInt(page);
			_this.render();
		}
	}
	this.pagination.events.arrows();

	this.fetch = function(settings) {
		settings.success = typeof settings.success === "function" ? settings.success : function() {};
		settings.error = typeof settings.error === "function" ? settings.error : function() {};

		var queryString = [];
		var data = this.buildParams();
		for(var key in data) {
			queryString.push(key + "=" + data[key]);
		}
		this.loader.show();
		fetch(_this.options.remoteURL + "?" + queryString.join("&"), {
			headers: {
				"X-Requested-With": "XMLHttpRequest"
			},
			cache: "no-cache"
		})
		.then(function(r) {
			if(!r.ok) {
				throw new Error("EvoTable: request to " + r.url + " failed with status " + r.status);
			}
			return r.json();
		})
		.then(function(data) {
			settings.success(data);
		})
		.catch(function(err) {
			settings.error(err);
		});
	}

	this.render = function() {
		if(this.rendering) {
			return false;
		}
		this.rendering = true;

		if(_this.options.fromRemote) {
			this.fetch({
				success: function(data) {
					_this.table.empty();
					_this.table.rows.collection = [];
					data.data.forEach(function(cells, rowIndex) {
						var row = _this.table.rows.create(cells);
						_this.table.rows.collection.push(row);
					});
					_this.pagination.init(data.recordsTotal, data.recordsFiltered);
					_this.table.rows.draw();
					_this.loader.hide();
					_this._onRender();
				},
				error: function(error) {
					console.error(error);
					_this.loader.hide();
					_this.rendering = false;
				}
			});
		}
		else {
			_this.ordering.reorder(function(rows) {
				_this.pagination.init(rows.length, rows.length);
				_this.table.rows.draw(rows);
			});
			this._onRender();
		}
	}

	this.init = function() {
		if(!_this.options.fromRemote) {
			this.table.rows.originalCcollection = Array.from(this.table.body().cloneNode(true).rows);
			this.table.rows.collection = Array.from(this.table.body().rows);
		}
		this.render();
		this._onInit();
	}

	this._onRender = function() {
		this.rendering = false;
		this.renderCount++;
		this.onRender();
	};
	this.onRender = function() {};

	this._onInit = function() {
		this.onInit();
	}
	this.onInit = function() {};
	this.init();
}