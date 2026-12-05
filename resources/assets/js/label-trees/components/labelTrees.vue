<template>
    <div class="label-trees">
        <div
            v-if="typeahead || clearable"
            class="label-trees__head"
            >
            <button
                v-if="clearable"
                @click="clear"
                class="btn btn-default"
                title="Clear selected labels"
                type="button"
                >
                <span class="fa fa-times fa-fw" aria-hidden="true"></span>
            </button>
            <typeahead
                ref="typeaheadInput"
                v-if="typeahead"
                more-info="tree.versionedName"
                placeholder="Find label"
                :items="typeaheadLabels"
                @select="handleSelect"
                ></typeahead>
            <button
                v-if="hasGuideline"
                @click="toggleFilterLabelsByGuideline"
                class="btn btn-default"
                :class="filterByGuidelineClass"
                title="Show only labels in guideline"
                type="button"
                >
                <span class="fa fa-clipboard-list fa-fw" aria-hidden="true"></span>
            </button>
        </div>
        <div class="label-trees__body">
            <label-tree
                v-if="hasFilteredFavourites"
                name="Favourites"
                :labels="filteredFavourites"
                :show-favourites="showFavourites"
                :showMoveButtonUp="false"
                :showMoveButtonDown="false"
                :flat="true"
                :showFavouriteShortcuts="true"
                :collapsible="collapsible"
                :labels-in-guideline="labelsInGuidelineSet"
                :filter-by-guideline="filterByGuideline"
                :enforce-guideline="isGuidelineEnforced"
                @select="handleSelect"
                @deselect="handleDeselect"
                @remove-favourite="handleRemoveFavourite"
                ></label-tree>
            <label-tree
                v-for="(tree, index) in sortedTrees"
                :key="tree.id"
                :showMoveButtonUp="sortable && index != 0"
                :showMoveButtonDown="sortable && index != sortedTrees.length - 1"
                :name="tree.versionedName"
                :icon="tree.icon_name"
                :labels="tree.labels"
                :multiselect="multiselect"
                :allow-select-siblings="allowSelectSiblings"
                :allow-select-children="allowSelectChildren"
                :show-favourites="showFavourites"
                :collapsible="collapsible"
                :labels-in-guideline="labelsInGuidelineSet"
                :filter-by-guideline="filterByGuideline"
                :enforce-guideline="isGuidelineEnforced"
                :can-have-more-favourites="canHaveMoreFavourites"
                @select="handleSelect"
                @deselect="handleDeselect"
                @add-favourite="handleAddFavourite"
                @remove-favourite="handleRemoveFavourite"
                @move-up="moveLabelTreesUp(tree.id)"
                @move-down="moveLabelTreesDown(tree.id)"
                ></label-tree>
        </div>
    </div>
</template>

<script>
import Keyboard from '@/core/keyboard.js';
import LabelTree from './labelTree.vue';
import mitt from 'mitt';
import Typeahead from './labelTypeahead.vue';
import {MAX_FAVOURITES} from '../constants.js';

/**
 * A component that displays a list of label trees.
 *
 * @type {Object}
 */
export default {
    emits: [
        'add-favourite',
        'clear',
        'deselect',
        'remove-favourite',
        'select',
    ],
    components: {
        typeahead: Typeahead,
        labelTree: LabelTree,
    },
    data() {
        return {
            favourites: [],
            customOrder: [],
            sortable: true,
            filterByGuidelineInternal: false,
        };
    },
    props: {
        trees: {
            type: Array,
            required: true,
        },
        id: {
            type: String,
        },
        typeahead: {
            type: Boolean,
            default: true,
        },
        clearable: {
            type: Boolean,
            default: true,
        },
        multiselect: {
            type: Boolean,
            default: false,
        },
        allowSelectSiblings: {
            type: Boolean,
            default: false,
        },
        allowSelectChildren: {
            type: Boolean,
            default: false,
        },
        showFavourites: {
            type: Boolean,
            default: false,
        },
        collapsible: {
            type: Boolean,
            default: true,
        },
        // Keyboard event listener set to use (in case there are other components using
        // the same shortcut keys on the same page).
        listenerSet: {
            type: String,
            default: 'default',
        },
        focusInput: {
            type: Boolean,
            default: false,
        },
        selectedFavouriteLabel: {
            type: Number,
            default: undefined,
        },
        // Sorting is disabled if IDs are not provided.
        sortingProjectIds: {
            type: Array,
            default: undefined,
        },
        labelsInGuideline: {
            type: Array,
            default: () => [],
        },
        // Only labels in the guideline can be selected (if there are any).
        enforceGuideline: {
            type: Boolean,
            default: false,
        },
    },
    computed: {
        customOrderStorageKeys() {
            return this.sortingProjectIds.map(id => `biigle.projects.${id}.label-trees.custom-order`)
        },
        sortedTrees() {
            return this.customOrder.map(id => this.trees.find(tree => id === tree.id));
        },
        localeCompareSupportsLocales() {
            try {
                'foo'.localeCompare('bar', 'i');
            } catch (e) {
                return e.name === 'RangeError';
            }

            return false;
        },
        labelsInGuidelineSet() {
            return new Set(this.labelsInGuideline);
        },
        hasGuideline() {
            return this.labelsInGuidelineSet.size > 0;
        },
        // All labels of all label trees in a flat, sorted list.
        labels() {
            let labels = [];
            this.trees.forEach(function (tree) {
                Array.prototype.push.apply(labels, tree.labels);
            });

            if (this.filterByGuideline) {
                labels = labels.filter(label => this.labelsInGuidelineSet.has(label.id));
            }

            if (this.localeCompareSupportsLocales) {
                // Use this to sort label names "naturally". This is only supported in
                // modern browsers, though.
                let collator = new Intl.Collator(undefined, {numeric: true, sensitivity: 'base'});
                labels.sort(function (a, b) {
                    return collator.compare(a.name, b.name);
                });
            } else {
                labels.sort(function (a, b) {
                    return a.name < b.name ? -1 : 1;
                });
            }

            return labels;
        },
        // This is separate from "labels" because "labels" is also used to restore the
        // favourites, which must not drop favourites outside of the guideline.
        typeaheadLabels() {
            if (this.isGuidelineEnforced && !this.filterByGuideline) {
                return this.labels.filter(this.isLabelAllowed);
            }

            return this.labels;
        },
        isGuidelineEnforced() {
            return this.enforceGuideline && this.hasGuideline;
        },
        favouriteIds() {
            return this.favourites.map((label) => label.id);
        },
        canHaveMoreFavourites() {
            return this.favourites.length < MAX_FAVOURITES;
        },
        filteredFavourites() {
            if (this.filterByGuideline) {
                return this.favourites.filter(label => this.labelsInGuidelineSet.has(label.id));
            }

            return this.favourites;
        },
        hasFavourites() {
            return this.favourites.length > 0;
        },
        hasFilteredFavourites() {
            return this.filteredFavourites.length > 0;
        },
        ownId() {
            if (this.id) {
                return this.id;
            }

            let ids = [];
            for (let prop in this.trees) {
                if (!this.trees.hasOwnProperty(prop)) {
                    continue;
                }

                ids.push(this.trees[prop].id);
            }

            return ids.sort().join('-');
        },
        favouriteStorageKey() {
            return `biigle.label-trees.${this.ownId}.favourites`;
        },
        treeIds() {
            return this.trees.map(tree => tree.id);
        },
        filterByGuideline() {
            return this.filterByGuidelineInternal && this.hasGuideline;
        },
        filterByGuidelineClass() {
            return {
                'active btn-info': this.filterByGuideline,
            };
        },
    },
    methods: {
        isLabelAllowed(label) {
            return !this.isGuidelineEnforced || this.labelsInGuidelineSet.has(label.id);
        },
        handleSelect(label, e) {
            if (label && this.isLabelAllowed(label)) {
                this.$emit('select', label, e);
                this.events.emit('select', {label, e});
            }
        },
        handleDeselect(label, e) {
            this.$emit('deselect', label, e);
            this.events.emit('deselect', {label, e});
        },
        clear() {
            this.$emit('clear');
            this.events.emit('clear');
        },
        handleAddFavourite(label) {
            if (this.canHaveMoreFavourites) {
                this.$emit('add-favourite', label);
                this.events.emit('add-favourite', label);
                this.favourites.push(label);
                this.updateFavouriteStorage();
            }
        },
        handleRemoveFavourite(label) {
            this.$emit('remove-favourite', label);
            this.events.emit('remove-favourite', label);
            let index = this.favourites.indexOf(label);
            if (index !== -1) {
                this.favourites.splice(index, 1);
            }
            this.updateFavouriteStorage();
        },
        updateFavouriteStorage() {
            if (this.hasFavourites) {
                localStorage.setItem(this.favouriteStorageKey, JSON.stringify(this.favouriteIds));
            } else {
                localStorage.removeItem(this.favouriteStorageKey);
            }
        },
        selectFavourite(index) {
            if (this.filteredFavourites[index]) {
                this.handleSelect(this.filteredFavourites[index]);
            }
        },
        on(key, fn) {
            this.events.on(key, fn);
        },
        moveLabelTreesUp(id) {
            let treeIdx = this.sortedTrees.findIndex(tree => id === tree.id);

            this.swapCustomOrderElements(treeIdx, treeIdx - 1);
            this.updateCustomOrderLocalStorage(this.customOrder);
        },
        moveLabelTreesDown(id) {
            let treeIdx = this.sortedTrees.findIndex(tree => id === tree.id);

            this.swapCustomOrderElements(treeIdx, treeIdx + 1);
            this.updateCustomOrderLocalStorage(this.customOrder);
        },
        swapCustomOrderElements(idx1, idx2) {
            this.customOrder[idx2] = this.customOrder.splice(idx1, 1, this.customOrder[idx2])[0];
        },
        updateCustomOrderLocalStorage(newCustomOrder) {
            this.customOrderStorageKeys.forEach(function (storageKey) {
                localStorage.setItem(storageKey, JSON.stringify(newCustomOrder));
            });
        },
        toggleFilterLabelsByGuideline() {
            this.filterByGuidelineInternal = !this.filterByGuidelineInternal;
        },
        deselectDisallowedLabels() {
            // Don't use "labels" because it may be filtered by the guideline.
            this.trees
                .flatMap(tree => tree.labels)
                .filter(label => label.selected && !this.isLabelAllowed(label))
                .forEach(label => this.handleDeselect(label));
        },
    },
    watch: {
        trees: {
            immediate: true,
            deep: true,
            handler(trees) {
                trees.forEach(function (tree) {
                    if (tree.version) {
                        tree.versionedName = tree.name + ' @ ' + tree.version.name;
                    } else {
                        tree.versionedName = tree.name;
                    }

                    tree.labels.forEach(function (label) {
                        label.tree = tree;
                    });
                });
            },
        },
        focusInput() {
            if (this.focusInput) {
                this.$refs.typeaheadInput.$el.querySelector('input').focus();
            }
        },
        selectedFavouriteLabel(index) {
            this.selectFavourite(index);
        },
        labelsInGuidelineSet() {
            this.deselectDisallowedLabels();
        },
        isGuidelineEnforced() {
            this.deselectDisallowedLabels();
        },
    },
    created() {
        this.events = mitt();

        this.sortable = this.sortingProjectIds !== undefined;

        // Use a set so duplicate inserts are handled automatically.
        let customOrderSet = new Set();

        if (this.sortable) {
            // If multiple label trees appear in multiple projects, and a volume is
            // attached to multiple projects, the projects with the lower ID will be
            // given priority. The user can just sort the new view. This sorting will
            // affect all the projects where the volume belongs to.
            for (let storageKey of this.customOrderStorageKeys) {
                let partialCustomOrder = JSON.parse(localStorage.getItem(storageKey));
                if (partialCustomOrder) {
                    partialCustomOrder.forEach(t => customOrderSet.add(t));
                }
            }

            // Remove label trees that were stored but are no longer attached to the
            // project.
            customOrderSet.forEach((id) => {
                if (!this.treeIds.includes(id)) {
                    customOrderSet.delete(id);
                }
            });
        }

        // Add label trees that might have been added after the custom order was
        // stored to local storage. Adds all IDs if no order was stored at all.
        this.treeIds.forEach(t => customOrderSet.add(t));

        this.customOrder = Array.from(customOrderSet);
    },
    mounted() {
        if (this.showFavourites) {
            let favouriteIds = JSON.parse(localStorage.getItem(this.favouriteStorageKey));
            if (favouriteIds) {
                // Keep the ordering of the favourites!
                let favouriteLabels = [];
                this.labels.forEach(function (label) {
                    let index = favouriteIds.indexOf(label.id);
                    if (index !== -1) {
                        favouriteLabels[index] = label;
                    }
                });
                // Remove 'undefined' items in case labels were deleted in the meantime
                favouriteLabels.filter(Boolean).forEach((label) => {
                    this.handleAddFavourite(label);
                });
            }

            let bindFavouriteKey = (key, index) => {
                Keyboard.on(key, () => {
                    this.selectFavourite(index);
                }, 0, this.listenerSet);
            };

            for (let i = 1; i <= 9; i++) {
                bindFavouriteKey(i.toString(), i - 1);
            }
            bindFavouriteKey('0', 9);
        }
    }
};
</script>
