<script>
import {Dropdown} from 'uiv';
import EditorMixin from '@/core/mixins/editor.vue';
import LabelTreesApi from '@/core/api/labelTree.js';
import LoaderMixin from '@/core/mixins/loader.vue';
import Messages from '@/core/messages/store.js';
import {handleErrorResponse} from '@/core/messages/store.js';

/**
 * The panel for editing the title information of a label tree
 */
export default {
    mixins: [
        LoaderMixin,
        EditorMixin,
    ],
    components: {
        dropdown: Dropdown,
    },
    data() {
        return {
            labelTree: null,
            icons: [],
            unavailableIcons: [],
            checkingIcons: false,
            iconAvailabilityError: false,
            iconRequestId: 0,
            iconDebounceTimeout: null,
            name: null,
            iconName: null,
            description: null,
            visibility: null,
            userId: null,
            redirectUrl: null,
            privateVisibilityId: null,
        };
    },
    computed: {
        isPrivate() {
            return this.labelTree.visibility === this.privateVisibilityId;
        },
        hasDescription() {
            return !!this.description;
        },
        isChanged() {
            return this.name !== this.labelTree.name || this.iconName !== this.labelTree.icon_name || this.description !== this.labelTree.description || parseInt(this.visibility) !== this.labelTree.visibility;
        },
        disabledClass() {
            return this.loading ? 'disabled' : '';
        },
    },
    watch: {
        name() {
            this.scheduleIconOptions();
        },
    },
    methods: {
        scheduleIconOptions() {
            clearTimeout(this.iconDebounceTimeout);
            this.iconRequestId++;
            this.unavailableIcons = [];
            this.checkingIcons = true;
            this.iconAvailabilityError = false;
            this.iconDebounceTimeout = setTimeout(this.fetchIconOptions, 250);
        },
        fetchIconOptions() {
            const requestId = ++this.iconRequestId;
            this.checkingIcons = true;
            this.iconAvailabilityError = false;
            LabelTreesApi.queryIconAvailability({
                name: this.name,
                tree_id: this.labelTree.id,
            })
                .then((response) => {
                    if (requestId === this.iconRequestId) {
                        this.unavailableIcons = response.body.unavailable;
                        this.checkingIcons = false;
                    }
                }, () => {
                    if (requestId === this.iconRequestId) {
                        this.iconAvailabilityError = true;
                    }
                })
                .finally(() => {
                    if (requestId === this.iconRequestId) {
                        this.checkingIcons = false;
                    }
                });
        },
        handleIconPickerToggle() {
            if (this.$refs.iconPicker.open) {
                clearTimeout(this.iconDebounceTimeout);
                this.fetchIconOptions();
            }
        },
        discardChanges() {
            this.finishEditing();
            this.name = this.labelTree.name;
            this.iconName = this.labelTree.icon_name;
            this.fetchIconOptions();
            this.description = this.labelTree.description;
            this.visibility = this.labelTree.visibility;
        },
        selectIcon(icon) {
            if (this.unavailableIcons.includes(icon)) {
                return;
            }

            this.iconName = icon;
            this.$refs.iconPicker.open = false;
        },
        handleIconPickerFocusout(event) {
            if (!this.$refs.iconPicker.contains(event.relatedTarget)) {
                this.$refs.iconPicker.open = false;
            }
        },
        handleIconPickerKeydown(event) {
            if (!this.$refs.iconPicker.open || event.key.length !== 1 || event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }

            event.preventDefault();
            this.$refs.iconPicker.open = false;
            const nameInput = this.$el.querySelector('.label-tree-name');
            nameInput.focus();
            nameInput.setRangeText(event.key, nameInput.selectionStart, nameInput.selectionEnd, 'end');
            nameInput.dispatchEvent(new Event('input', {bubbles: true}));
        },
        leaveTree() {
            let confirmed = confirm(`Do you really want to revoke your membership of label tree '${this.labelTree.name}'?`);

            if (confirmed) {
                this.startLoading();
                LabelTreesApi.removeUser({
                    id: this.labelTree.id,
                    user_id: this.userId,
                })
                .then(this.treeLeft, handleErrorResponse)
                .finally(this.finishLoading);
            }
        },
        treeLeft() {
            if (this.isPrivate) {
                Messages.success('You left the label tree. Redirecting...');
                setTimeout(() => location.href = this.redirectUrl, 2000);
            } else {
                location.reload();
            }
        },
        deleteTree() {
            let confirmed = confirm(`Do you really want to delete the label tree '${this.labelTree.name}'?`);

            if (confirmed) {
                this.startLoading();
                LabelTreesApi.delete({id: this.labelTree.id})
                    .then(this.treeDeleted, handleErrorResponse)
                    .finally(this.finishLoading);
            }
        },
        treeDeleted() {
            Messages.success('The label tree was deleted. Redirecting...');
            setTimeout(() => location.href = this.redirectUrl, 2000);
        },
        saveChanges() {
            this.startLoading();
            LabelTreesApi.update({id: this.labelTree.id}, {
                    name: this.name,
                    icon_name: this.iconName,
                    description: this.description,
                    visibility: this.visibility,
                })
                .then(this.changesSaved, handleErrorResponse)
                .finally(this.finishLoading);
        },
        changesSaved() {
            this.labelTree.name = this.name;
            this.labelTree.icon_name = this.iconName;
            this.labelTree.description = this.description;
            this.labelTree.visibility = parseInt(this.visibility);
            this.finishEditing();
        },
    },
    created() {
        this.privateVisibilityId = biigle.$require('labelTrees.privateVisibilityId');
        this.labelTree = biigle.$require('labelTrees.labelTree');
        this.icons = biigle.$require('labelTrees.icons');
        this.userId = biigle.$require('labelTrees.userId');
        this.redirectUrl = biigle.$require('labelTrees.redirectUrl');
        // Duplicate the label tree properties so they can be changed and possibly
        // discarded without affecting the original label tree object.
        this.name = this.labelTree.name;
        this.iconName = this.labelTree.icon_name;
        this.description = this.labelTree.description;
        this.visibility = this.labelTree.visibility;
    },
};
</script>
