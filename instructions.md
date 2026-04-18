**PROJECT TITLE:**
Advanced Web-Based Embedded Carbon Calculator (DesignBuilder-Style) using Pure PHP Backend

---

**PROJECT OVERVIEW:**
I want to develop a **fully functional, production-ready web application** similar in concept to DesignBuilder, focused on **embedded carbon analysis of buildings**.

The system must:

* Accept **3D building model uploads**
* Extract geometry and material data
* Calculate **embodied carbon using LCA datasets**
* Run **multiple advanced optimization algorithms (10–12)** in parallel (implemented strictly in PHP)
* Provide **comparative analytics, graphs, and downloadable outputs**

---

**CRITICAL TECHNICAL CONSTRAINT (MANDATORY):**

* Frontend: **HTML, CSS, JavaScript only**
* Backend: **PURE PHP ONLY**
* ❌ No Python
* ❌ No Node.js
* ❌ No external APIs for computation
* ❌ No server-side frameworks requiring special hosting

The system must run on **standard Hostinger shared hosting** without special configurations.

---

**CORE FUNCTIONAL REQUIREMENTS:**

### 1. USER INTERFACE (DESIGNBUILDER-LIKE)

Develop a professional UI with:

* Dashboard layout:

  * Project creation panel
  * Model upload section (drag & drop)
  * Material assignment interface
  * Simulation control panel

* Input fields:

  * Building type
  * Location
  * Lifecycle stages (A1–A5 minimum)
  * Material properties (editable)

---

### 2. 3D MODEL HANDLING (PHP-BASED)

* Accept file formats:

  * `.obj`
  * `.gltf` (basic parsing)
  * `.ifc` (simplified parsing)

* PHP must:

  * Parse geometry (vertices, faces)
  * Estimate volumes and areas
  * Map elements to materials

* If full IFC parsing is complex:

  * Implement **simplified structured parser**
  * Or allow **manual mapping fallback UI**

---

### 3. EMBODIED CARBON ENGINE

Implement in PHP:

* Material quantity extraction

* Carbon factor mapping (from:

  * ICE database (static JSON)
  * EPD-style dataset)

* Calculate:

  * Total embodied carbon
  * Per-material carbon
  * Per-element carbon

---

### 4. MULTI-ALGORITHM OPTIMIZATION ENGINE (PURE PHP)

You MUST implement **10–12 optimization algorithms in PHP**, including:

#### Required:

* MOPSO (Multi-Objective Particle Swarm Optimization)
* NSGA-II
* NSGA-III

#### Additional (select at least 7–9 more):

* MOEA/D
* Grey Wolf Optimizer (GWO)
* Differential Evolution (DE)
* Artificial Bee Colony (ABC)
* Ant Colony Optimization (ACO)
* Whale Optimization Algorithm (WOA)
* Firefly Algorithm
* Harmony Search

#### Hybrid Algorithms (at least 2):

* Example:

  * MOPSO + Local Search
  * GWO + Adaptive Mutation

---

### 5. PARALLEL EXECUTION (PHP-COMPATIBLE)

Since true multithreading is limited in PHP:

Implement **simulated parallel execution using:**

* Batch processing loops
* Multi-request execution (AJAX calls triggering separate runs)
* Background processing using:

  * PHP sessions
  * File-based job queues

Each algorithm must:

* Run independently
* Use identical inputs
* Store results separately

---

### 6. RESULT STORAGE SYSTEM

* Store outputs in:

  * JSON files OR MySQL database

Each algorithm output must include:

* Total carbon result
* Iteration-wise convergence
* Pareto solutions
* Execution time

---

### 7. VISUALIZATION (FRONTEND JS)

Use:

* Chart.js (preferred)

Display:

1. **Comparison Graph**

   * Bar chart of carbon outputs

2. **Convergence Graph**

   * Multi-line chart (iterations vs performance)

3. **Pareto Front**

   * Scatter plot

4. **Algorithm Ranking Table**

---

### 8. DOWNLOADABLE OUTPUTS

Provide buttons for:

* Download CSV (all algorithm results)
* Download JSON (raw data)
* Download Graphs (PNG export via canvas)

---

### 9. SYSTEM ARCHITECTURE (STRICT PHP FLOW)

Structure:

* `/index.php` → Main UI
* `/upload.php` → Handles model upload
* `/parse_model.php` → Extract geometry
* `/carbon_engine.php` → Carbon calculations
* `/run_algorithms.php` → Executes all algorithms
* `/algorithms/` → Individual PHP implementations
* `/results/` → Stored outputs
* `/download.php` → Export files

---

### 10. PERFORMANCE STRATEGY

* Optimize loops and memory usage in PHP
* Use:

  * Efficient arrays
  * Minimal redundant computation
* Allow:

  * Adjustable iteration counts
  * Lightweight mode for large models

---

### 11. ERROR HANDLING

* Handle:

  * Invalid file formats
  * Large file uploads
  * Algorithm timeouts

Provide user-friendly messages.

---

### 12. DELIVERABLES (MANDATORY)

You must provide:

1. ✅ Complete working code (NO placeholders)
2. ✅ All PHP algorithm implementations
3. ✅ Frontend UI fully functional
4. ✅ Folder structure ready to upload to Hostinger
5. ✅ Sample test files
6. ✅ Deployment instructions (step-by-step)

---

### 13. DOCUMENTATION

Include:

* Explanation of each algorithm
* How parallel execution is simulated
* Data flow diagram
* Instructions for extending algorithms

---

### 14. IMPORTANT INSTRUCTIONS

* Do NOT give partial implementations
* Do NOT skip algorithms
* Do NOT suggest external tools
* Everything must run using **only PHP + HTML/JS**

---

### 15. FINAL EXPECTATION

The final system should behave like:

> A **DesignBuilder-inspired embedded carbon simulation platform**, enhanced with **multi-algorithm optimization and comparison**, running entirely on a **PHP-based server environment**.

---

**END OF PROMPT**