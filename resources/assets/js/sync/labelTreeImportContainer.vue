<script>
import ImportApi from './api/import.js';
import ImportContainer from './mixins/importContainer.vue';
import LabelTreeImportContainer from './mixins/labelTreeImportContainer.vue';
import LabelTreeIconPicker from '@/label-trees/components/labelTreeIconPicker.vue';
import {handleErrorResponse} from '@/core/messages/store.js';

/**
 * View model for the label tree import container
 */
export default{
    components: {
        LabelTreeIconPicker,
    },
    mixins: [
        ImportContainer,
        LabelTreeImportContainer,
    ],
    data() {
        return {
            importToken: null,
            adminRoleId: null,
            labelTreeIcons: [],
            labelCandidates: [],
            conflictingParents: [],
            userCandidates: [],
            labelTreeCandidates: [],
            chosenLabelTrees: [],
            chosenLabels: [],
        };
    },
    computed: {
        chosenUsers() {
            let chosenIds = [];
            this.chosenLabelTrees.forEach((labelTree) => {
                labelTree.members.forEach((member) => {
                    if (member.role === this.adminRoleId && chosenIds.indexOf(member.id) === -1) {
                        chosenIds.push(member.id);
                    }
                });
            });

            return chosenIds
                .filter((id) => this.userMap.hasOwnProperty(id))
                .map((id) => this.userMap[id]);
        },
        hasChosenUsers() {
            return this.chosenUsers.length > 0;
        },
        labels() {
            return this.labelCandidates.map(function (label) {
                label.description = 'Label tree: ' + label.label_tree_name;

                return label;
            });
        },
        hasNoChosenItems() {
            return this.chosenLabelTrees.length === 0 && this.chosenLabels.length === 0;
        },
        submitTitle() {
            if (this.hasNoChosenItems) {
                return 'Choose label trees or labels to import';
            } else if (this.hasUnresolvedIconConflicts) {
                return 'Choose different icons for label trees with the same name';
            } else if (this.hasUnresolvedConflicts) {
                return 'Resolve the label conflicts';
            }

            return 'Perform the import';
        },
        chosenLabelTreeIds() {
            return this.chosenLabelTrees.map((item) => item.id);
        },
        chosenLabelIds() {
            return this.chosenLabels.map((item) => item.id);
        },
        hasUnresolvedIconConflicts() {
            const usedIcons = {};

            return this.getTreesToImport().some((tree) => {
                if (tree.version || !tree.icon_name) {
                    return false;
                }

                const name = tree.import_name || tree.name;
                if (!this.labelTreeIcons.includes(tree.icon_name) || (tree.unavailable_icons || []).includes(tree.icon_name) || (usedIcons[name] || []).includes(tree.icon_name)) {
                    return true;
                }

                usedIcons[name] = [...(usedIcons[name] || []), tree.icon_name];

                return false;
            });
        },
    },
    methods: {
        handleChosenLabelTrees(items) {
            this.chosenLabelTrees = items;
        },
        handleChosenLabels(items) {
            this.chosenLabels = items;
        },
        getTreesToImport() {
            const trees = [...this.chosenLabelTrees];
            this.chosenLabelTrees.forEach((tree) => {
                if (tree.version) {
                    const master = this.labelTreeCandidates.find((candidate) => Number(candidate.id) === Number(tree.version.label_tree_id));
                    if (master && !trees.some((candidate) => candidate.id === master.id)) {
                        trees.push(master);
                    }
                }
            });

            return trees;
        },
        getUnavailableIcons(tree) {
            const unavailable = new Set(tree.unavailable_icons || []);
            const name = tree.import_name || tree.name;

            this.labelTreeCandidates.forEach((otherTree) => {
                if (otherTree.id !== tree.id && !otherTree.version && (otherTree.import_name || otherTree.name) === name && otherTree.icon_name) {
                    unavailable.add(otherTree.icon_name);
                }
            });

            return [...unavailable];
        },
        performImport() {
            this.startLoading();
            let payload = {};
            if (this.chosenLabelTreeIds.length < this.labelTreeCandidates.length) {
                payload.only_label_trees = this.chosenLabelTreeIds;
            }

            if (this.chosenLabelIds.length < this.labelCandidates.length) {
                payload.only_labels = this.chosenLabelIds;
            }

            payload.label_tree_icons = this.labelTreeCandidates.reduce((icons, tree) => {
                icons[tree.id] = tree.version ? null : tree.icon_name;

                return icons;
            }, {});

            if (this.hasConflictingLabels) {
                payload.name_conflicts = this.nameConflictResolutions;
                payload.parent_conflicts = this.parentConflictResolutions;
            }

            ImportApi.update({token: this.importToken}, payload)
                .then(this.importSuccess, handleErrorResponse)
                .finally(this.finishLoading);
        },
    },
    created() {
        this.importToken = biigle.$require('sync.importToken');
        this.adminRoleId = biigle.$require('sync.adminRoleId');
        this.labelTreeIcons = biigle.$require('sync.labelTreeIcons');
        this.labelCandidates = biigle.$require('sync.labelCandidates');
        this.conflictingParents = biigle.$require('sync.conflictingParents');
        this.userCandidates = biigle.$require('sync.userCandidates');
        this.labelTreeCandidates =
            biigle.$require('sync.labelTreeCandidates').map(function (tree) {
                tree.import_name = tree.import_name || tree.name;
                if (tree.version) {
                    tree.name = tree.name + ' @ ' + tree.version.name;
                }

                return tree;
            });
    },
};
</script>
