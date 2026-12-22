<script>
import Keyboard from '@/core/keyboard.js';
import LabelbotWorker from '../workers/labelbot.js?worker';
import LabelbotWorkerUrl from '../workers/labelbot.js?worker&url';
import Messages from '@/core/messages/store.js';
import {TIMEOUTS} from '../components/labelbotPopup.vue';

// This used to be higher to allow multiple popups at the same time but we found that
// only a single popup at a time supports a more efficient workflow.
const MAX_OVERLAY_COUNT = 1;

export const LABELBOT_STATES = {
    INITIALIZING: 'initializing',
    COMPUTING: 'computing',
    READY: 'ready',
    BUSY: 'busy',
    NOLABELS: 'nolabels',
    CORSERROR: 'corserror',
    OFF: 'off'
};

export default {
    data() {
        return {
            labelbotModel: null,
            labelbotState: LABELBOT_STATES.OFF,
            labelbotOverlays: [],
            focusedPopupKey: -1,
            labelbotRequestsInFlight: 0,
            labelbotMaxRequests: 1,
            labelbotMessageID: 0,
            labelbotWorker: null,
            labelbotWorkerReady: false,
            labelBotWorkerListeners: [],
            labelbotTimeout: TIMEOUTS.length - 1, // off
        };
    },
    computed: {
        labelbotIsActive() {
            return this.labelbotState === LABELBOT_STATES.INITIALIZING || this.labelbotState === LABELBOT_STATES.READY || this.labelbotState === LABELBOT_STATES.COMPUTING || this.labelbotState === LABELBOT_STATES.BUSY;
        },
        // We use the request counter instead of the COMPUTING state to block navigation,
        // because the state can change (e.g. LabelBOT is turned off or a 429 is
        // received) while a request is still pending.
        labelbotHasPendingRequests() {
            return this.labelbotRequestsInFlight > 0;
        },
        labelbotOverlayCount() {
            return this.labelbotOverlays.length;
        },
    },
    methods: {
        handleLabelbotWorkerMessage(e) {
            this.labelBotWorkerListeners
                .filter(l => l.matchFn(e))
                .map(l => this.labelBotWorkerListeners.splice(this.labelBotWorkerListeners.indexOf(l), 1))
                .flat()
                .forEach(l => l.resolve(e));
        },
        handleLabelbotWorkerError(e) {
            this.labelBotWorkerListeners
                .filter(l => l.matchFn(e))
                .map(l => this.labelBotWorkerListeners.splice(this.labelBotWorkerListeners.indexOf(l), 1))
                .flat()
                .forEach(l => l.reject(e));
        },
        addLabelbotWorkerListener(matchFn) {
            return new Promise((resolve, reject) => {
                this.labelBotWorkerListeners.push({
                    matchFn: matchFn,
                    resolve: resolve,
                    reject: reject,
                });
            });
        },
        getWorker() {
            if (import.meta.env.DEV) {
                // This is a workaround to support loading of a web worker via cross
                // origin during local development. This code does not correctly resolve
                // ORT binary URLs in production, though, so it is only enabled in dev.
                // See: https://github.com/vitejs/vite/issues/13680
                const url = new URL(LabelbotWorkerUrl, import.meta.url);
                const js = `import ${JSON.stringify(url)}`;
                const blob = new Blob([js], {type: "application/javascript"});
                const objURL = URL.createObjectURL(blob);
                const worker = new Worker(objURL, {type: "module"});
                worker.addEventListener("error", () => URL.revokeObjectURL(objURL));

                return worker;
            }

            return new LabelbotWorker();
        },
        async initLabelbotWorker() {
            this.labelbotWorker = this.getWorker();
            this.labelbotWorker.addEventListener('message', this.handleLabelbotWorkerMessage);
            this.labelbotWorker.addEventListener('error', this.handleLabelbotWorkerError);

            this.updateLabelbotState(LABELBOT_STATES.INITIALIZING);
            const modelUrl = biigle.$require('labelbot.onnxUrl');

            this.addLabelbotWorkerListener(e => e.data?.type === 'init')
                .then((e) => {
                    if (e.data?.error) {
                        throw e.data.error;
                    }

                    this.labelbotWorkerReady = true;

                    // Don't turn LabelBOT on again if it was turned off (e.g. by
                    // selecting a label) while the worker was initializing.
                    if (this.labelbotState === LABELBOT_STATES.INITIALIZING) {
                        this.updateLabelbotState(LABELBOT_STATES.READY);
                    }
                })
                .catch((e) => {
                    Messages.danger('LabelBOT could not be initialized.');
                    this.updateLabelbotState(LABELBOT_STATES.OFF);
                    this.labelbotWorker.terminate();
                    this.labelbotWorker = null;

                    throw e;
                });

            this.labelbotWorker.postMessage({type: 'init', url: modelUrl});
        },
        generateFeatureVector(labelbotImage) {
            const labelbotMessageID = this.labelbotMessageID++;
            const promise = this.addLabelbotWorkerListener(
                e => labelbotMessageID === e.data?.labelbotMessageID
            ).then(e => e.data.vector);

            this.labelbotWorker.postMessage({
                type: 'run',
                image: labelbotImage,
                labelbotMessageID: labelbotMessageID
            });

            return promise;
        },
        showLabelbotPopup(annotation) {
            this.labelbotOverlays.push(annotation);
            this.focusedPopupKey = annotation.id ?? annotation.feature.ol_uid;
            Keyboard.setActiveSet('labelbot');
        },
        updateLabelbotState(labelbotState) {
            this.labelbotState = labelbotState;
        },
        closeLabelbotPopup(annotation) {
            const index = this.labelbotOverlays.indexOf(annotation);
            if (index !== -1) {
                this.labelbotOverlays.splice(index, 1);
                const lastOverlay = this.labelbotOverlays[this.labelbotOverlays.length - 1];

                if (lastOverlay) {
                    this.focusedPopupKey = lastOverlay.id ?? lastOverlay.feature.ol_uid;
                } else {
                    Keyboard.setActiveSet('default');
                }
            }
        },
        closeAllLabelbotPopups() {
            this.labelbotOverlays = [];
            this.focusedPopupKey = -1;
            Keyboard.setActiveSet('default');
        },
        // Apply the annotation filter but keep annotations with an open LabelBOT popup.
        // The popup is anchored to the feature of the annotation, which only exists if
        // the annotation is not filtered. This happens if the label that LabelBOT
        // attached to a new annotation doesn't match the filter.
        filterAnnotationsKeepingLabelbot(filter, annotations) {
            const filtered = filter.filter(annotations);
            const labelbotIds = this.labelbotOverlays
                .map(a => a.id ?? a.pendingAnnotation?.id)
                .filter(id => id !== undefined && id !== null);

            if (labelbotIds.length === 0) {
                return filtered;
            }

            const filteredSet = new Set(filtered);

            // Preserve the original order of the annotations.
            return annotations.filter(a => filteredSet.has(a) || labelbotIds.includes(a.id));
        },
        changeLabelbotFocusedPopup(annotation) {
            this.focusedPopupKey = annotation.id ?? annotation.feature.ol_uid;
        },
        saveLabelbotAnnotation(annotation, saveCallback) {
            if (this.labelbotState === LABELBOT_STATES.INITIALIZING) {
                return Promise.reject({body: {message: 'LabelBOT is not finished initializing.'}});
            }

            if (this.labelbotRequestsInFlight >= this.labelbotMaxRequests) {
                return Promise.reject({body: {message: `You already have ${this.labelbotMaxRequests} pending LabelBOT requests. Please wait for one to complete before submitting a new one.`}});
            }

            this.updateLabelbotState(LABELBOT_STATES.COMPUTING);

            // Make sure the LabelBOT image, feature, pending video annotation and the
            // remove callback are not sent in the API request to create the annotation.
            const labelbotImage = annotation.labelbotImage;
            delete annotation.labelbotImage;

            const feature = annotation.feature;
            delete annotation.feature;

            // JSON serialization drops functions, but we drop the callback manually anyway
            const removeCallback = annotation.removeCallback;
            delete annotation.removeCallback;

            // Needed only in case of video annotations
            let pendingVideoAnnotation;
            if (annotation.pendingAnnotation) {
                pendingVideoAnnotation = annotation.pendingAnnotation;
                delete annotation.pendingAnnotation;
            }

            // We save the shape in case LabelBOT returns no results
            // as the shape property is overwritten in the create API function
            const shape = annotation.shape;

            this.labelbotRequestsInFlight += 1;

            return this.generateFeatureVector(labelbotImage)
                .then((featureVector) => {
                    annotation.feature_vector = featureVector;

                    return saveCallback(annotation);
                })
                .then(savedAnnotation => {
                    // Don't turn LabelBOT on again if the user turned it off while the
                    // request was pending.
                    if (this.labelbotIsActive && this.labelbotRequestsInFlight === 1) {
                        this.updateLabelbotState(LABELBOT_STATES.READY);
                    }
                    if (!savedAnnotation) {
                        // We return annotation and not savedAnnotation, because savedAnnotation is null 
                        annotation.feature = feature;
                        annotation.labelbotNoResults = true;
                        annotation.shape = shape;
                        annotation.removeCallback = removeCallback;

                        if (pendingVideoAnnotation) {
                            annotation.pendingAnnotation = pendingVideoAnnotation;
                        }

                        delete annotation.feature_vector;

                        return annotation;
                    }
                    return savedAnnotation;
                })
                .catch((e) => {
                    // Don't turn LabelBOT on again if the user turned it off while the
                    // request was pending.
                    if (this.labelbotIsActive) {
                        if (e.status === 429) {
                            this.updateLabelbotState(LABELBOT_STATES.BUSY);
                        } else if (this.labelbotRequestsInFlight === 1) {
                            this.updateLabelbotState(LABELBOT_STATES.READY);
                        }
                    }

                    throw e;
                })
                .finally(() => {
                    if (this.labelbotRequestsInFlight > 0) {
                        this.labelbotRequestsInFlight -= 1;
                    }
                });
        },
        initLabelBot() {
            // Label trees may not be set if the user can't annotate.
            if (!Array.isArray(this.labelTrees) || !this.labelTrees.some(t => t.labels.length > 0)) {
                this.updateLabelbotState(LABELBOT_STATES.NOLABELS);
            }

            this.labelbotMaxRequests = biigle.$require('labelbot.max_requests');
        },
    },
    watch: {
        labelbotIsActive(active) {
            if (!active) {
                return;
            }

            if (!this.labelbotWorker) {
                this.initLabelbotWorker();
            } else if (!this.labelbotWorkerReady) {
                // LabelBOT was turned off and on again while the worker is still
                // initializing.
                this.updateLabelbotState(LABELBOT_STATES.INITIALIZING);
            }
        },
        image(image) {
            if (image?.crossOrigin) {
                this.updateLabelbotState(LABELBOT_STATES.CORSERROR);
            } else if (this.labelbotState === LABELBOT_STATES.CORSERROR) {
                this.updateLabelbotState(LABELBOT_STATES.OFF);
            }
        },
        imageIndex() {
            if (this.labelbotOverlays.length > 0) {
                this.closeAllLabelbotPopups();
            }
        },
        labelbotOverlayCount(count) {
            if (count > MAX_OVERLAY_COUNT) {
                this.closeLabelbotPopup(this.labelbotOverlays[0]);
            }
        },
    },
};
</script>
