<script>
import EntityChooser from './components/entityChooser.vue';
import ExportApi from './api/export.js';
import LabelTreesApi from '@/core/api/labelTree.js';
import LoaderMixin from '@/core/mixins/loader.vue';
import Messages from '@/core/messages/store.js';
import UsersApi from '@/core/api/users.js';
import VolumesApi from '@/core/api/volumes.js';
import {handleErrorResponse} from '@/core/messages/store.js';
import {Tabs} from 'uiv';
import {Tab} from 'uiv';

/**
 * View model for the export container
 */
let fetchEntitiesApi = {
    volumes: VolumesApi,
    labelTrees: LabelTreesApi,
    users: UsersApi,
};

let storeExportApi = {
    volumes: (data) => ExportApi.saveVolumes(data),
    labelTrees: (data) => ExportApi.saveLabelTrees(data),
    users: (data) => ExportApi.saveUsers(data),
};

export default {
    mixins: [LoaderMixin],
    components: {
        tabs: Tabs,
        tab: Tab,
        entityChooser: EntityChooser,
    },
    data() {
        return {
            allowedExports: [],
            entities: {
                volumes: [],
                labelTrees: [],
                users: [],
            },
            chosenEntities: {
                volumes: [],
                labelTrees: [],
                users: [],
            },
            currentTab: 0,
            descriptions: {
                volumes: '',
                labelTrees: '',
                users: '',
            },
            volumeIconMap: {},
        };
    },
    computed: {
        indexMap() {
            // Do it like this because the ordering in allowedExports may be
            // arbitrary but the ordering in indexMap must match the tabs in the
            // view.
            return ['volumes', 'labelTrees', 'users']
                .filter((item) => this.allowedExports.indexOf(item) !== -1);
        },
        volumes() {
            return this.entities.volumes.map((volume) => {
                volume.description = volume.projects
                    .map((project) => project.name)
                    .join(', ');

                volume.icon = this.volumeIconMap[volume.media_type];

                return volume;
            });
        },
        labelTrees() {
            return this.entities.labelTrees.map(function (tree) {
                if (!tree.originalName) {
                    tree.originalName = tree.name;
                }

                if (tree.version) {
                    tree.name = tree.originalName + ' @ ' + tree.version.name;
                }

                return tree;
            });
        },
        users() {
            return this.entities.users.map(function (user) {
                user.name = user.firstname + ' ' + user.lastname;
                if (user.email) {
                    user.description = user.email;
                }

                return user;
            });
        },
        hasNoChosenVolumes() {
            return this.chosenEntities.volumes.length === 0;
        },
        hasNoChosenLabelTrees() {
            return this.chosenEntities.labelTrees.length === 0;
        },
        hasNoChosenUsers() {
            return this.chosenEntities.users.length === 0;
        },
    },
    methods: {
        handleSwitchedTab(index) {
            this.currentTab = index;
        },
        fetchEntities(name) {
            if (this.entities[name].length === 0) {
                this.startLoading();
                fetchEntitiesApi[name].get()
                    .then((response) => this.entities[name] = response.data, handleErrorResponse)
                    .finally(this.finishLoading);
            }
        },
        handleChosenVolumes(volumes) {
            this.chosenEntities.volumes = volumes;
        },
        getEntitySelection(type) {
            let entities = this.entities[type];
            let chosenEntities = this.chosenEntities[type];

            if ((entities.length / 2) > chosenEntities.length) {
                return {only: chosenEntities.map((e) => e.id)};
            }

            return {
                except: entities
                    .filter((e) => chosenEntities.indexOf(e) === -1)
                    .map((e) => e.id),
            };
        },
        requestVolumeExport() {
            return this.requestExport('volumes');
        },
        requestLabelTreeExport() {
            return this.requestExport('labelTrees');
        },
        requestUserExport() {
            return this.requestExport('users');
        },
        requestExport(type) {
            if (this.chosenEntities[type].length === 0) {
                return Promise.resolve();
            }

            this.startLoading();
            const name = type === 'labelTrees' ? 'label tree' : type.slice(0, -1);
            let data = {
                description: this.descriptions[type],
                ...this.getEntitySelection(type),
            };

            return storeExportApi[type](data)
                .then(() => {
                    this.descriptions[type] = '';
                    Messages.success(`The ${name} export was requested. You will be notified when it is ready.`);
                }, handleErrorResponse)
                .finally(this.finishLoading);
        },
        handleChosenLabelTrees(labelTrees) {
            this.chosenEntities.labelTrees = labelTrees;
        },
        handleChosenUsers(users) {
            this.chosenEntities.users = users;
        },
    },
    watch: {
        currentTab(index) {
            this.fetchEntities(this.indexMap[index]);
        },
    },
    created() {
        this.allowedExports = biigle.$require('sync.allowedExports');
        let mediaTypes = biigle.$require('sync.mediaTypes');
        this.volumeIconMap[mediaTypes.image] = 'image';
        this.volumeIconMap[mediaTypes.video] = 'film';

        this.fetchEntities(this.indexMap[0]);
    },
};
</script>
