import FilterList from '../components/filterListComponent.vue';
import FilterSelect from '../components/filterSelectComponent.vue';
import LabelTypeahead from '@/label-trees/components/labelTypeahead.vue';
import VolumesApi from '../api/volumes.js';
import {handleErrorResponse} from '@/core/messages/store.js';

/**
 * Get the API query parameters of the optional count restriction of a filter rule.
 *
 * @param {Object} restriction Object with the `operator` ('lt', 'eq' or 'gt') and the `count`.
 *
 * @return {Object}
 */
let getRestrictionParams = function (restriction) {
    if (!restriction) {
        return {};
    }

    return {operator: restriction.operator, count: restriction.count};
};

let imageLabelsFilter = {
    id: 'fileLabels',
    types: ['image'],
    label: 'image labels',
    help: "All images that (don't) have image labels attached.",
    listComponent: {
        extends: FilterList,
        data() {
            return {
                name: 'image labels',
            };
        },
    },
    countable: true,
    getSequence(volumeId, data, restriction) {
        return VolumesApi.queryFilesWithFileLabels({
            id: volumeId,
            ...getRestrictionParams(restriction),
        });
    },
};

let videoLabelsFilter = {
    id: 'fileLabels',
    types: ['video'],
    label: 'video labels',
    help: "All videos that (don't) have video labels attached.",
    listComponent: {
        extends: FilterList,
        data() {
            return {
                name: 'video labels',
            };
        },
    },
    countable: true,
    getSequence(volumeId, data, restriction) {
        return VolumesApi.queryFilesWithFileLabels({
            id: volumeId,
            ...getRestrictionParams(restriction),
        });
    },
};

let imageLabelFilter = {
    id: 'imageLabel',
    types: ['image'],
    label: 'image label',
    help: "All images that (don't) have the given image label attached.",
    listComponent: {
        extends: FilterList,
        data() {
            return {
                name: 'image label',
            };
        },
    },
    selectComponent: {
        extends: FilterSelect,
        components: {
            typeahead: LabelTypeahead,
        },
        data() {
            return {
                placeholder: 'Label name',
            };
        },
        created() {
            VolumesApi.queryUsedFileLabels({id: this.volumeId})
                .then(this.gotItems, handleErrorResponse);
        },
    },
    getSequence(volumeId, label) {
        return VolumesApi.queryFilesWithLabel({id: volumeId, label_id: label.id});
    },
};

let videoLabelFilter = {
    id: 'videoLabel',
    types: ['video'],
    label: 'video label',
    help: "All videos that (don't) have the given video label attached.",
    listComponent: {
        extends: FilterList,
        data() {
            return {
                name: 'video label',
            };
        },
    },
    selectComponent: {
        extends: FilterSelect,
        components: {
            typeahead: LabelTypeahead,
        },
        data() {
            return {
                placeholder: 'Label name',
            };
        },
        created() {
            VolumesApi.queryUsedFileLabels({id: this.volumeId})
                .then(this.gotItems, handleErrorResponse);
        },
    },
    getSequence(volumeId, label) {
        return VolumesApi.queryFilesWithLabel({id: volumeId, label_id: label.id});
    },
};

let imageLabelUserFilter = {
    id: 'imageLabelUser',
    types: ['image'],
    label: 'image label from user',
    help: "All images that (don't) have one or more image labels attached by the given user.",
    listComponent: {
        extends: FilterList,
        data() {
            return {
                name: 'image label from user',
            };
        },
    },
    selectComponent: {
        extends: FilterSelect,
        data() {
            return {
                placeholder: 'User name',
                typeaheadMoreInfo: 'affiliation',
            };
        },
        created() {
            VolumesApi.queryUsers({id: this.volumeId})
                .then(this.parseUsernames, handleErrorResponse)
                .then(this.gotItems);
        },
    },
    countable: true,
    getSequence(volumeId, user, restriction) {
        return VolumesApi.queryFilesWithLabelFromUser({
            id: volumeId,
            user_id: user.id,
            ...getRestrictionParams(restriction),
        });
    },
};

let videoLabelUserFilter = {
    id: 'videoLabelUser',
    types: ['video'],
    label: 'video label from user',
    help: "All videos that (don't) have one or more video labels attached by the given user.",
    listComponent: {
        extends: FilterList,
        data() {
            return {
                name: 'video label from user',
            };
        },
    },
    selectComponent: {
        extends: FilterSelect,
        data() {
            return {
                placeholder: 'User name',
                typeaheadMoreInfo: 'affiliation',
            };
        },
        created() {
            VolumesApi.queryUsers({id: this.volumeId})
                .then(this.parseUsernames, handleErrorResponse)
                .then(this.gotItems);
        },
    },
    countable: true,
    getSequence(volumeId, user, restriction) {
        return VolumesApi.queryFilesWithLabelFromUser({
            id: volumeId,
            user_id: user.id,
            ...getRestrictionParams(restriction),
        });
    },
};

let filenameFilter = {
    id: 'filename',
    types: ['image', 'video'],
    label: 'filename',
    help: "All :types that (don't) have a filename matching the given pattern. A pattern may contain the wildcard character * that matches any string of zero or more characters.",
    listComponent: {
        extends: FilterList,
        computed: {
            dataName() {
                return this.rule.data;
            },
        },
    },
    selectComponent: {
        template: `<div class="filter-select">
            <div class="typeahead">
                <input class="form-control" type="text" v-model="selectedItem" placeholder="Filename pattern">
            </div>
            <button type="submit" class="btn btn-default" @click="submit" :disabled="!selectedItem || null">Add rule</button>
        </div>`,
        emits: ['select'],
        data() {
            return {
                selectedItem: null,
            };
        },
        methods: {
            submit() {
                this.$emit('select', this.selectedItem);
            },
        },
    },
    getSequence(volumeId, pattern) {
        return VolumesApi.queryFilesWithFilename({
            id: volumeId,
            pattern: pattern,
        });
    },
};

let annotationFilter = {
    id: 'annotations',
    types: ['image', 'video'],
    label: 'annotations',
    help: "All :types that (don't) contain annotations.",
    listComponent: FilterList,
    countable: true,
    getSequence(volumeId, data, restriction) {
        return VolumesApi.queryFilesWithAnnotations({
            id: volumeId,
            ...getRestrictionParams(restriction),
        });
    },
};

let annotationLabelFilter = {
    id: 'annotationLabels',
    types: ['image', 'video'],
    label: 'annotation with label',
    help: "All :types that (don't) contain one or more annotations with the given label.",
    listComponent: {
        extends: FilterList,
        data() {
            return {name: 'annotation with label'};
        },
    },
    selectComponent: {
        extends: FilterSelect,
        components: {
            typeahead: LabelTypeahead,
        },
        data() {
            return {
                placeholder: 'Label name',
            };
        },
        created() {
            VolumesApi.queryAnnotationLabels({id: this.volumeId})
                .then(this.gotItems, handleErrorResponse);
        },
    },
    countable: true,
    getSequence(volumeId, label, restriction) {
        return VolumesApi.queryFilesWithAnnotationLabel({
            id: volumeId,
            label_id: label.id,
            ...getRestrictionParams(restriction),
        });
    }
};

let annotationUserFilter = {
    id: 'annotationUser',
    types: ['image', 'video'],
    label: 'annotations from user',
    help: "All :types that (don't) contain one or more annotations from the given user.",
    listComponent: {
        extends: FilterList,
        data() {
            return {name: 'annotations from user'};
        },
    },
    selectComponent: {
        extends: FilterSelect,
        data() {
            return {
                placeholder: 'User name',
                typeaheadMoreInfo: 'affiliation',
            };
        },
        created() {
            VolumesApi.queryUsers({id: this.volumeId})
                .then(this.parseUsernames, handleErrorResponse)
                .then(this.gotItems);
        },
    },
    countable: true,
    getSequence(volumeId, user, restriction) {
        return VolumesApi.queryFilesWithAnnotationFromUser({
            id: volumeId,
            user_id: user.id,
            ...getRestrictionParams(restriction),
        });
    },
};

/**
 * Store for the volume image filters
 */
export default [
    // default filters
    imageLabelsFilter,
    videoLabelsFilter,
    imageLabelFilter,
    videoLabelFilter,
    imageLabelUserFilter,
    videoLabelUserFilter,
    filenameFilter,
    annotationFilter,
    annotationLabelFilter,
    annotationUserFilter,
];
