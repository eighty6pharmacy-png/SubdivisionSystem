// Dijkstra Algorithm Implementation for GeoJSON network

class Graph {
    constructor() {
        this.nodes = new Map();
    }

    addNode(name, data = {}) {
        this.nodes.set(name, { edges: [], data: data });
    }

    addEdge(source, dest, weight) {
        if (!this.nodes.has(source) || !this.nodes.has(dest)) return;
        this.nodes.get(source).edges.push({ node: dest, weight: weight });
        // Assume undirected graph for road network
        this.nodes.get(dest).edges.push({ node: source, weight: weight });
    }

    clone() {
        let newGraph = new Graph();
        for (let [nodeName, nodeData] of this.nodes.entries()) {
            // Shallow clone edges and data
            newGraph.nodes.set(nodeName, {
                edges: [...nodeData.edges],
                data: { ...nodeData.data }
            });
        }
        return newGraph;
    }

    dijkstra(start, end) {
        let distances = new Map();
        let previous = new Map();
        let unvisited = new Set(this.nodes.keys());

        for (let node of this.nodes.keys()) {
            distances.set(node, Infinity);
            previous.set(node, null);
        }
        distances.set(start, 0);

        while (unvisited.size > 0) {
            let currNode = null;
            let minDistance = Infinity;
            for (let node of unvisited) {
                if (distances.get(node) < minDistance) {
                    minDistance = distances.get(node);
                    currNode = node;
                }
            }

            if (currNode === null || currNode === end) break;
            unvisited.delete(currNode);

            for (let edge of this.nodes.get(currNode).edges) {
                let alt = distances.get(currNode) + edge.weight;
                if (alt < distances.get(edge.node)) {
                    distances.set(edge.node, alt);
                    previous.set(edge.node, currNode);
                }
            }
        }

        let path = [];
        let curr = end;
        if (previous.get(curr) !== null || curr === start) {
            while (curr !== null) {
                path.unshift(curr);
                curr = previous.get(curr);
            }
        }
        return path;
    }

    removeEdge(source, dest) {
        if (this.nodes.has(source)) {
            let nodeData = this.nodes.get(source);
            nodeData.edges = nodeData.edges.filter(e => e.node !== dest);
        }
        if (this.nodes.has(dest)) {
            let nodeData = this.nodes.get(dest);
            nodeData.edges = nodeData.edges.filter(e => e.node !== source);
        }
    }

    alternativePath(start, end) {
        const primaryPath = this.dijkstra(start, end);
        if (primaryPath.length <= 2) return []; // Not enough edges to find a meaningful alternative

        // Try removing the middle edge to force a significant detour
        const midIndex = Math.floor(primaryPath.length / 2);
        const nodeA = primaryPath[midIndex - 1];
        const nodeB = primaryPath[midIndex];

        let tempGraph = this.clone();
        tempGraph.removeEdge(nodeA, nodeB);
        
        let altPath = tempGraph.dijkstra(start, end);
        
        // If disconnected, try removing the first edge instead
        if (altPath.length === 0 || altPath[altPath.length - 1] !== end) {
            let tempGraph2 = this.clone();
            tempGraph2.removeEdge(primaryPath[0], primaryPath[1]);
            altPath = tempGraph2.dijkstra(start, end);
            if (altPath.length === 0 || altPath[altPath.length - 1] !== end) return [];
        }
        
        // Ensure it's actually different (sometimes graphs have only 1 path)
        if (altPath.join(',') === primaryPath.join(',')) return [];
        
        return altPath;
    }

    alternativePaths(start, end, maxAlternatives = 2) {
        const primaryPath = this.dijkstra(start, end);
        if (primaryPath.length <= 2) return [];

        const pathWeight = (path) => {
            let total = 0;
            for (let i = 0; i < path.length - 1; i++) {
                const nodeData = this.nodes.get(path[i]);
                if (!nodeData) continue;
                const edge = nodeData.edges.find(e => e.node === path[i + 1]);
                if (edge) total += edge.weight;
            }
            return total;
        };

        const primaryKey = primaryPath.join(',');
        const primaryWeight = pathWeight(primaryPath);
        const seenKeys = new Set([primaryKey]);
        const results = [];

        const tryRemoveEdge = (path, idx) => {
            if (!path || idx < 1 || idx >= path.length) return null;
            const tempGraph = this.clone();
            tempGraph.removeEdge(path[idx - 1], path[idx]);
            const cand = tempGraph.dijkstra(start, end);
            if (!cand || cand.length < 2 || cand[cand.length - 1] !== end) return null;
            const key = cand.join(',');
            if (seenKeys.has(key)) return null;
            const candWeight = pathWeight(cand);
            if (primaryWeight > 0 && candWeight > primaryWeight * 1.85) return null;
            return { path: cand, key, weight: candWeight };
        };

        const len = primaryPath.length;
        const candidateIndices = [
            Math.floor(len / 2),
            Math.max(1, Math.floor(len / 3)),
            Math.min(len - 1, Math.floor((len * 2) / 3)),
            1,
            len - 1
        ];

        const uniqueIndices = [...new Set(candidateIndices)];
        for (const idx of uniqueIndices) {
            if (results.length >= maxAlternatives) break;
            const found = tryRemoveEdge(primaryPath, idx);
            if (found) {
                seenKeys.add(found.key);
                results.push(found);
            }
        }

        // If we found 1 alternative and still need another, probe removing the midpoint of the first alternative + primary
        if (results.length === 1 && maxAlternatives >= 2) {
            const firstAlt = results[0].path;
            const altMid = Math.floor(firstAlt.length / 2);
            const priMid = Math.floor(primaryPath.length / 2);
            if (altMid >= 1 && altMid < firstAlt.length && priMid >= 1 && priMid < primaryPath.length) {
                const tempGraph = this.clone();
                tempGraph.removeEdge(primaryPath[priMid - 1], primaryPath[priMid]);
                tempGraph.removeEdge(firstAlt[altMid - 1], firstAlt[altMid]);
                const cand = tempGraph.dijkstra(start, end);
                if (cand && cand.length >= 2 && cand[cand.length - 1] === end) {
                    const key = cand.join(',');
                    const candWeight = pathWeight(cand);
                    if (!seenKeys.has(key) && (primaryWeight === 0 || candWeight <= primaryWeight * 1.85)) {
                        seenKeys.add(key);
                        results.push({ path: cand, key, weight: candWeight });
                    }
                }
            }
        }

        results.sort((a, b) => a.weight - b.weight);
        return results.slice(0, maxAlternatives).map(r => r.path);
    }
}

window.DijkstraGraph = Graph;
