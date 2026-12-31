Ext.define('Limas.Components.Widgets.FieldSelector', {
	extend: 'Ext.tree.Panel',
	xtype: 'modelFieldSelector',
	store: {
		folderSort: true,
		sorters: [
			{
				property: 'text',
				direction: 'ASC'
			}
		]
	},
	useArrows: true,
	model: null,
	selModel: {
		mode: 'MULTI'
	},

	/**
	 * @var {Array} Contains the nodes which are checked by default
	 */
	initiallyChecked: [],
	/**
	 * @var {Boolean} True to recurse into associations, false otherwise
	 */
	recurseSubModels: true,
	/**
	 * @var {Array} An array which excludes the fields listed
	 */
	excludeFields: [],
	/**
	 * @var {Array} An array which excludes the models listed
	 */
	excludeModels: [],
	useCheckBoxes: true,

	initComponent: function () {
		this.callParent(arguments);
		this.visitedModels = [];

		let rootNode = this.getRootNode();
		rootNode.set('text', this.sourceModel.getName());
		this.treeMaker(rootNode, this.sourceModel, '', undefined, []);
		rootNode.expand();
	},
	/**
	 * Builds the field tree recursively. Handles infinite recursions (e.g. in trees).
	 *
	 * @param {Ext.data.NodeInterface} node The current node
	 * @param {Ext.data.Model} model The model
	 * @param {String} prefix The prefix. Omit if first called
	 * @param {Function} callback Te callback, optional
	 * @param {Array}  originalVisitedModels The visited models in te subtree. Omit
	 */
	treeMaker: function (node, model, prefix, callback, originalVisitedModels) {
		let fields = model.getFields(),
			checked, newNode, i, j, childNode,
			skipSubModel = false, associationAlreadyProcessed,
			visitedModels = originalVisitedModels.slice(0);
		visitedModels.push(model.getName());

		for (i = 0; i < fields.length; i++) {
			if (!fields[i]['persist']) {
				continue;
			}
			// Plain (auto-typed) fields don't carry a `reference` key at all —
			// the old `=== null` check missed the undefined case and the else
			// branch then NPE'd on `reference.cls.getName()`. Surfaced after
			// Part gained the transient `paramValues` field.
			if (!fields[i].reference) {
				checked = Ext.Array.contains(this.initiallyChecked, prefix + fields[i].name);

				if (!Ext.Array.contains(this.excludeFields, prefix + fields[i].name)) {
					newNode = {
						text: fields[i].name,
						leaf: true,
						data: {
							name: prefix + fields[i].name,
							type: 'field'
						}
					};

					if (this.useCheckBoxes) {
						newNode.checked = checked;
					}
					node.appendChild(newNode);
				}
			} else {
				if (this.recurseSubModels) {
					// `reference.cls` is null when the target class hasn't been
					// resolved by the schema yet (e.g. references a class that
					// isn't defined or got declared too late). Skip rather than
					// NPE; the field still won't be selectable but the dialog
					// at least renders.
					let refCls = fields[i].reference && fields[i].reference.cls;
					if (!refCls) {
						continue;
					}
					skipSubModel = false;
					for (j = 0; j < visitedModels.length; j++) {
						if (visitedModels[j] === refCls.getName()) {
							skipSubModel = true;
						}
					}

					for (j = 0; j < this.excludeModels.length; j++) {
						if (this.excludeModels[j] === refCls.getName()) {
							skipSubModel = true;
						}
					}

					if (skipSubModel === false) {
						childNode = node.appendChild({
							text: fields[i].name,
							expanded: false,
							data: {
								name: prefix + fields[i].name,
								type: 'manytoone',
								reference: refCls,
								model: refCls.getName()
							},
							leaf: false
						});

						this.treeMaker(childNode, refCls, prefix + fields[i].name + ".", callback, visitedModels);
					}
				}
			}
		}

		let associations = model.associations;
		for (i in associations) {
			associationAlreadyProcessed = false;
			// A declared to-many relation has no backing field on this model;
			// the inverse sides ExtJS generates for other models' references do. (`storeName` only exists once a record's association store
			// was instantiated, so testing for it made these folders come and go with what had been opened earlier in the session.)
			if (this.recurseSubModels && associations[i].isMany === true && associations[i].association && !associations[i].association.field) {
				for (j = 0; j < visitedModels.length; j++) {
					if (visitedModels[j] === associations[i].type) {
						associationAlreadyProcessed = true;
					}
				}
				if (Ext.Array.contains(this.excludeModels, associations[i].type)) {
					associationAlreadyProcessed = true;
				}

				if (!associationAlreadyProcessed) {
					childNode = node.appendChild({
						text: associations[i].role,
						expanded: false,
						data: {
							name: prefix + associations[i].role,
							type: 'onetomany',
							reference: associations[i].cls
						},
						leaf: false
					});

					if (callback !== undefined) {
						childNode.set(callback(associations[i].cls, childNode));
					}

					this.treeMaker(childNode, associations[i].cls, prefix + associations[i].role + ".", callback, visitedModels);
				}
			}
		}
	}
});
